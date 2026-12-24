<?php

namespace App\Modules\Monitoring\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Alerts;
use App\Modules\Core\Support\Audit;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Distributions\Enums\RecipientStatus;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Feedback\Actions\RegisterFeedbackCase;
use App\Modules\Monitoring\Models\PdmInterview;
use App\Modules\Monitoring\Models\PdmSurvey;
use Illuminate\Support\Facades\DB;

class ManageSurvey
{
    public const MAX_ATTEMPTS = 3;

    /** Draws a random sample of households that received assistance. */
    public function create(Distribution $distribution, User $user, ?int $sampleSize = null): PdmSurvey
    {
        if (! in_array($distribution->status, [DistributionStatus::InProgress, DistributionStatus::Closed], true)) {
            throw new BusinessRuleException('pdm_distribution_not_started');
        }
        if (PdmSurvey::where('distribution_id', $distribution->id)->exists()) {
            throw new BusinessRuleException('pdm_exists');
        }
        $received = $distribution->recipients()->where('status', RecipientStatus::Received)->with('household')->get();
        if ($received->isEmpty()) {
            throw new BusinessRuleException('pdm_no_recipients');
        }
        // Default: 10% of those reached, at least 10 and at most 60.
        $size = min($received->count(), $sampleSize ?? max(10, min(60, (int) ceil($received->count() * 0.1))));
        $sample = $received->shuffle()->take($size);

        return DB::transaction(function () use ($distribution, $user, $sample, $size) {
            $survey = PdmSurvey::create(['distribution_id' => $distribution->id, 'sample_size' => $size,
                'due_date' => now()->addDays(14)->toDateString(), 'created_by' => $user->id]);
            foreach ($sample as $recipient) {
                PdmInterview::create(['survey_id' => $survey->id, 'recipient_id' => $recipient->id, 'household_id' => $recipient->household_id]);
            }
            Audit::record('pdm.survey_created', $survey, ['distribution' => $distribution->code, 'sample' => $size]);

            // Interviewers: field officers who serve the sampled households.
            foreach ($sample->groupBy(fn ($r) => $r->household->office_id) as $officeId => $rows) {
                Alerts::send(Alerts::usersWith('monitoring.collect', $officeId)->filter(fn ($u) => $u->office_id === $officeId),
                    'pdm_assigned', ['count' => $rows->count(), 'code' => $distribution->code], "/monitoring/{$survey->ulid}");
            }

            return $survey;
        });
    }

    /**
     * Records the call or visit. "unreachable" can be retried up to three times.
     * A report of being asked to pay goes straight to the fraud focal point as a restricted case.
     */
    public function record(PdmInterview $interview, string $outcome, array $data, User $user): PdmInterview
    {
        if ($interview->survey->status !== 'open') {
            throw new BusinessRuleException('pdm_closed');
        }
        if (! in_array($interview->status, ['pending', 'unreachable'], true) || $interview->attempts >= self::MAX_ATTEMPTS) {
            throw new BusinessRuleException('pdm_already_done');
        }

        return DB::transaction(function () use ($interview, $outcome, $data, $user) {
            $update = ['status' => $outcome, 'attempts' => $interview->attempts + 1, 'interviewer_id' => $user->id, 'method' => $data['method'] ?? 'phone'];
            if ($outcome === 'completed') {
                $answers = collect(PdmInterview::QUESTIONS)->mapWithKeys(fn ($allowed, $q) => [$q => $data['answers'][$q]])->all();
                $update += ['answers' => $answers, 'comment' => $data['comment'] ?? null, 'completed_at' => now()];
                if ($answers['asked_to_pay'] === 'yes') {
                    $distribution = $interview->survey->distribution;
                    $case = app(RegisterFeedbackCase::class)->handle([
                        'office_id' => $interview->household->office_id,
                        'project_id' => $distribution->project_id,
                        'household_reference' => $interview->household->reference,
                        'channel' => 'monitoring_call',
                        'category' => 'fraud',
                        'description' => trim(__('pdm.fraud_case_text', ['code' => $distribution->code], 'ar').' '.($data['payment_details'] ?? '')),
                    ], $user);
                    $update['feedback_case_id'] = $case->id;
                }
            }
            $interview->update($update);
            Audit::record('pdm.interview_'.$outcome, $interview);

            return $interview;
        });
    }

    public function close(PdmSurvey $survey): void
    {
        $survey->update(['status' => 'closed', 'closed_at' => now()]);
        Audit::record('pdm.survey_closed', $survey);
    }
}
