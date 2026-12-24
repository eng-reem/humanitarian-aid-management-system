<?php

namespace App\Modules\Programmes\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Programmes\Enums\ProjectStatus;
use App\Modules\Programmes\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Moves a project through its lifecycle (doc 08 §3), checking the guards.
 */
class TransitionProject
{
    public function handle(Project $project, string $transition, User $user, ?string $reason = null): Project
    {
        $definition = ProjectStatus::transitions()[$transition] ?? null;
        if (! $definition || ! in_array($project->status, $definition[0], true)) {
            throw new BusinessRuleException('invalid_state_transition');
        }
        [, $target, $permission] = $definition;

        if (! $user->allows($permission, 'projects:write')) {
            throw new AuthorizationException;
        }

        // FR-PRG-7: a budget and at least one grant allocation before activation.
        if ($transition === 'activate' && ((float) $project->budget <= 0 || ! $project->allocations()->exists())) {
            throw new BusinessRuleException('project_activation_requirements_not_met');
        }
        if ($transition === 'close' && $project->distributions()
            ->whereIn('status', [DistributionStatus::Planned, DistributionStatus::InProgress])->exists()) {
            throw new BusinessRuleException('project_has_open_work');
        }
        if ($transition === 'cancel' && ! $reason) {
            throw new BusinessRuleException('reason_required');
        }

        $from = $project->status->value;
        $project->update(['status' => $target]);
        Audit::record('project.'.$transition, $project, array_filter(['from' => $from, 'to' => $target->value, 'reason' => $reason]));

        return $project;
    }
}
