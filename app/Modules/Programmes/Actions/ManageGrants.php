<?php

namespace App\Modules\Programmes\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Programmes\Enums\ProjectStatus;
use App\Modules\Programmes\Models\Donor;
use App\Modules\Programmes\Models\Grant;
use App\Modules\Programmes\Models\GrantAllocation;
use App\Modules\Programmes\Models\GrantReport;
use App\Modules\Programmes\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Donors, grants, allocations and donor report deadlines, shared by the web and the API.
 * - Allocations never exceed the grant (FR-PRG-3, AC-4): checked inside a lock, so two
 *   allocations saved at the same moment cannot both pass.
 * - A grant's amount cannot drop below what is already allocated; its currency is fixed once allocated.
 * - Closed grants and closed or cancelled projects are not re-allocated.
 */
class ManageGrants
{
    public function saveDonor(?Donor $donor, array $data, User $user): Donor
    {
        $donor ??= new Donor;
        $donor->fill($data)->save();
        Audit::record($donor->wasRecentlyCreated ? 'donor.created' : 'donor.updated', $donor, ['fields' => array_keys($donor->getChanges())], $user->id);

        return $donor;
    }

    public function saveGrant(?Grant $grant, array $data, User $user): Grant
    {
        return DB::transaction(function () use ($grant, $data, $user) {
            if ($grant) {
                $grant = Grant::lockForUpdate()->findOrFail($grant->id);
                $allocated = $grant->allocated();
                if (isset($data['amount']) && (float) $data['amount'] < $allocated) {
                    throw ValidationException::withMessages(['amount' => __('errors.grant_amount_below_allocated', ['allocated' => number_format($allocated, 2)])]);
                }
                if (isset($data['currency']) && $data['currency'] !== $grant->currency && $allocated > 0) {
                    throw ValidationException::withMessages(['currency' => __('errors.grant_currency_locked')]);
                }
            }
            $grant ??= new Grant;
            if (($data['currency'] ?? $grant->currency) === config('aid.currency')) {
                $data['exchange_rate'] = 1;   // a shekel grant needs no rate
            }
            $grant->fill($data)->save();
            Audit::record($grant->wasRecentlyCreated ? 'grant.created' : 'grant.updated', $grant, ['fields' => array_keys($grant->getChanges())], $user->id);

            return $grant;
        });
    }

    /** Sets the project's share of the grant (replaces an earlier amount). */
    public function allocate(Grant $grant, Project $project, float $amount, User $user): GrantAllocation
    {
        return DB::transaction(function () use ($grant, $project, $amount, $user) {
            $grant = Grant::lockForUpdate()->findOrFail($grant->id);
            $this->ensureOpen($grant, $project);
            $others = (float) $grant->allocations()->where('project_id', '!=', $project->id)->sum('amount');
            if ($others + $amount > (float) $grant->amount) {
                throw ValidationException::withMessages(['amount' => __('errors.allocation_exceeds_grant', [
                    'available' => number_format((float) $grant->amount - $others, 2), 'currency' => $grant->currency,
                ])]);
            }
            $allocation = GrantAllocation::updateOrCreate(['grant_id' => $grant->id, 'project_id' => $project->id], ['amount' => $amount]);
            Audit::record('grant.allocated', $grant, ['project' => $project->code, 'amount' => $amount, 'currency' => $grant->currency], $user->id);

            return $allocation;
        });
    }

    public function removeAllocation(Grant $grant, Project $project, User $user): void
    {
        $this->ensureOpen($grant, $project);
        if ($project->status === ProjectStatus::Active && $project->allocations()->count() === 1) {
            throw new BusinessRuleException('last_allocation_of_active_project');
        }
        $grant->allocations()->where('project_id', $project->id)->delete();
        Audit::record('grant.allocation_removed', $grant, ['project' => $project->code], $user->id);
    }

    public function addReport(Grant $grant, array $data, User $user): GrantReport
    {
        $report = $grant->reports()->create($data);
        Audit::record('grant.report_scheduled', $grant, ['report' => $report->ulid, 'due_date' => $report->due_date->toDateString()], $user->id);

        return $report;
    }

    public function submitReport(GrantReport $report, User $user): void
    {
        if ($report->submitted_at) {
            throw new BusinessRuleException('report_already_submitted');
        }
        $report->update(['submitted_at' => now(), 'submitted_by' => $user->id]);
        Audit::record('grant.report_submitted', $report->grant, ['report' => $report->ulid, 'late' => $report->due_date->lt(today())], $user->id);
    }

    public function removeReport(GrantReport $report, User $user): void
    {
        if ($report->submitted_at) {
            throw new BusinessRuleException('report_already_submitted');
        }
        Audit::record('grant.report_removed', $report->grant, ['report' => $report->ulid], $user->id);
        $report->delete();
    }

    /**
     * Funding of a project: each grant's share, the total in shekels, the gap to the budget,
     * and a warning when the project runs outside every funding grant's period (FR-PRG-8).
     */
    public static function funding(Project $project): array
    {
        $allocations = $project->allocations()->with('grant.donor')->get();
        $rows = $allocations->map(fn (GrantAllocation $a) => [
            'grant_id' => $a->grant->ulid, 'donor' => $a->grant->donor->name, 'reference' => $a->grant->donor_reference,
            'title' => $a->grant->title, 'amount' => (float) $a->amount, 'currency' => $a->grant->currency,
            'shekels' => $a->grant->toShekels((float) $a->amount), 'period' => [$a->grant->start_date->toDateString(), $a->grant->end_date->toDateString()],
            'grant_status' => $a->grant->status,
        ])->values();
        $funded = round($rows->sum('shekels'), 2);
        // Part of the project's period is not covered by any funding grant (a warning, not a block).
        $outside = $allocations->isNotEmpty() && (
            $project->start_date->lt($allocations->min(fn ($a) => $a->grant->start_date))
            || $project->end_date->gt($allocations->max(fn ($a) => $a->grant->end_date)));

        return [
            'rows' => $rows->all(),
            'funded' => $funded,
            'budget' => (float) $project->budget,
            'gap' => round((float) $project->budget - $funded, 2),
            'share' => (float) $project->budget > 0 ? (int) round($funded * 100 / (float) $project->budget) : null,
            'outside_grant_period' => $outside,
            'donors' => $rows->pluck('donor')->unique()->values()->all(),
        ];
    }

    private function ensureOpen(Grant $grant, Project $project): void
    {
        if ($grant->status === 'closed') {
            throw new BusinessRuleException('grant_closed');
        }
        if (in_array($project->status, [ProjectStatus::Closed, ProjectStatus::Cancelled], true)) {
            throw new BusinessRuleException('project_not_editable');
        }
    }
}
