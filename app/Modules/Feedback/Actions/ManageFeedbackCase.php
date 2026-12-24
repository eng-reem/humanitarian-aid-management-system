<?php

namespace App\Modules\Feedback\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Feedback\Enums\FeedbackStatus;
use App\Modules\Feedback\Models\FeedbackCase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Case handling: lifecycle, assignment, referral and notes. Every step is added to the timeline. */
class ManageFeedbackCase
{
    public function transition(FeedbackCase $case, string $name, User $user, array $data = []): FeedbackCase
    {
        $this->authorise($case, $user);
        [$from, $to] = FeedbackStatus::TRANSITIONS[$name] ?? [[], null];
        if (! in_array($case->status->value, $from, true)) {
            throw new BusinessRuleException('invalid_state_transition');
        }

        $changes = ['status' => $to];
        $note = $data['note'] ?? null;
        switch ($name) {
            case 'acknowledge':
            case 'start':
                $changes['acknowledged_at'] = $case->acknowledged_at ?? now();
                break;
            case 'resolve':
                if (blank($data['resolution'] ?? null)) {
                    throw new BusinessRuleException('resolution_required');
                }
                $changes += ['resolution' => $data['resolution'], 'resolved_at' => now(), 'acknowledged_at' => $case->acknowledged_at ?? now()];
                $note = $data['resolution'];
                break;
            case 'close':
                // CFM-R6: record whether the complainant was informed, and why not.
                $informed = filter_var($data['complainant_informed'] ?? null, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
                if ($informed === null || (! $informed && blank($note) && ! $case->anonymous)) {
                    throw new BusinessRuleException('reason_required');
                }
                $changes += ['complainant_informed' => $informed, 'closed_at' => now()];
                break;
            case 'reopen':
                if (blank($note)) {
                    throw new BusinessRuleException('reason_required');
                }
                $changes += ['resolved_at' => null, 'closed_at' => null, 'complainant_informed' => null];
                break;
        }

        return DB::transaction(function () use ($case, $user, $changes, $note, $name, $to) {
            $case->update($changes);
            $case->updates()->create(['user_id' => $user->id, 'type' => 'status', 'status' => $to, 'body' => $note, 'created_at' => now()]);
            Audit::record('feedback.'.$name, $case);

            return $case;
        });
    }

    public function assign(FeedbackCase $case, User $assignee, User $user): FeedbackCase
    {
        $this->authorise($case, $user);
        if (! $case->status->isOpen()) {
            throw new BusinessRuleException('invalid_state_transition');
        }
        // CFM-R4 / SOD-3: never assigned to the person the case is about.
        if ($case->concerned_user_id === $assignee->id) {
            throw new BusinessRuleException('feedback_assignee_concerned');
        }
        $allowed = $assignee->is_active !== false && $assignee->canSeeOffice($case->office_id)
            && ($case->sensitivity === 'restricted' ? $assignee->can('feedback.restricted.manage') : $assignee->can('feedback.manage'));
        if (! $allowed) {
            throw new BusinessRuleException('feedback_assignee_not_allowed');
        }

        return DB::transaction(function () use ($case, $assignee, $user) {
            $status = FeedbackStatus::InProgress;
            $case->update(['assigned_to' => $assignee->id, 'status' => $status, 'acknowledged_at' => $case->acknowledged_at ?? now()]);
            $case->updates()->create(['user_id' => $user->id, 'type' => 'assignment', 'status' => $status->value, 'body' => $assignee->name, 'created_at' => now()]);
            Audit::record('feedback.assigned', $case, ['assignee' => $assignee->id]);
            if (! $assignee->is($user)) {
                \App\Modules\Core\Support\Alerts::send([$assignee], 'feedback_assigned', ['reference' => $case->reference], "/feedback/{$case->ulid}");
            }

            return $case;
        });
    }

    public function refer(FeedbackCase $case, string $to, ?string $note, User $user): FeedbackCase
    {
        $this->authorise($case, $user);
        if (! $case->status->isOpen()) {
            throw new BusinessRuleException('invalid_state_transition');
        }
        $case->update(['referred_to' => $to, 'status' => FeedbackStatus::InProgress, 'acknowledged_at' => $case->acknowledged_at ?? now()]);
        $case->updates()->create(['user_id' => $user->id, 'type' => 'referral', 'status' => 'in_progress', 'body' => trim($to.($note ? ' — '.$note : '')), 'created_at' => now()]);
        Audit::record('feedback.referred', $case);

        return $case;
    }

    public function note(FeedbackCase $case, string $body, User $user): void
    {
        $this->authorise($case, $user);
        $case->updates()->create(['user_id' => $user->id, 'type' => 'note', 'body' => $body, 'created_at' => now()]);
        $case->touch();
    }

    private function authorise(FeedbackCase $case, User $user): void
    {
        if (! $case->canBeManagedBy($user)) {
            throw new AuthorizationException;
        }
    }
}
