<?php

namespace App\Modules\Feedback\Actions;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Support\Alerts;
use App\Modules\Core\Support\Audit;
use App\Modules\Core\Support\BlindIndex;
use App\Modules\Feedback\Models\FeedbackCase;
use Illuminate\Support\Facades\DB;

/**
 * Intake of a feedback case (web, API or hotline integration).
 * Sensitivity comes from the category (CFM-R2) and cannot be lowered at intake;
 * due dates come from priority (CFM-R5).
 */
class RegisterFeedbackCase
{
    public function handle(array $data, User $user): FeedbackCase
    {
        [$sensitivity, $defaultPriority] = config('aid.feedback.categories.'.$data['category']);
        $priority = $sensitivity === 'restricted' ? 'urgent' : ($data['priority'] ?? $defaultPriority);
        $anonymous = (bool) ($data['anonymous'] ?? false);

        $household = null;
        if (! empty($data['household_reference'])) {
            $household = Household::visibleTo($user)->where('reference', strtoupper(trim($data['household_reference'])))->first();
        }

        return DB::transaction(function () use ($data, $user, $sensitivity, $priority, $anonymous, $household) {
            $now = now();
            $sla = config('aid.feedback.sla');
            $case = FeedbackCase::create([
                'reference' => 'CFM-TMP-'.uniqid(),
                'office_id' => $data['office_id'] ?? $user->office_id,
                'project_id' => $data['project_id'] ?? null,
                'household_id' => $household?->id,
                'channel' => $data['channel'],
                'category' => $data['category'],
                'sensitivity' => $sensitivity,
                'priority' => $priority,
                'status' => 'received',
                'anonymous' => $anonymous,
                'complainant_name' => $anonymous ? null : ($data['complainant_name'] ?? null),
                'complainant_phone' => $anonymous || empty($data['complainant_phone']) ? null : '+'.BlindIndex::normalisePhone($data['complainant_phone']),
                'complainant_gender' => $data['complainant_gender'] ?? null,
                'complainant_age_group' => $data['complainant_age_group'] ?? null,
                'governorate' => $data['governorate'] ?? $household?->current_governorate,
                'description' => $data['description'],
                'concerned_user_id' => $data['concerned_user_id'] ?? null,
                'acknowledge_due_at' => FeedbackCase::addWorkingDays($now, $sensitivity === 'restricted' ? 1 : $sla['acknowledge'][$priority]),
                'resolve_due_at' => FeedbackCase::addWorkingDays($now, $sla['resolve'][$priority]),
                'created_by' => $user->id,
            ]);
            $case->update(['reference' => sprintf('CFM-%s-%s-%05d', config('aid.code_prefix'), $now->year, $case->id)]);
            $case->updates()->create(['user_id' => $user->id, 'type' => 'status', 'status' => 'received', 'created_at' => $now]);
            // The audit log never carries the category of a restricted case.
            Audit::record('feedback.received', $case, $sensitivity === 'restricted' ? [] : ['category' => $case->category]);
            // Restricted and urgent cases alert the people who handle them; the alert carries only the reference.
            if ($sensitivity === 'restricted') {
                Alerts::send(Alerts::usersWith('feedback.restricted.manage', $case->office_id), 'restricted_case', ['reference' => $case->reference], "/feedback/{$case->ulid}");
            } elseif ($priority === 'urgent') {
                Alerts::send(Alerts::usersWith('feedback.manage', $case->office_id), 'urgent_case', ['reference' => $case->reference], "/feedback/{$case->ulid}");
            }

            return $case;
        });
    }
}
