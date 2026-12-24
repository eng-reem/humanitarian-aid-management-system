<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Beneficiaries\Enums\EnrolmentStatus;
use App\Modules\Beneficiaries\Models\Enrolment;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Distributions\Enums\RecipientStatus;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Programmes\Enums\ProjectStatus;
use App\Modules\Programmes\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Every KPI is computed from operational records, within the user's scope.
 * There is no mock data in dashboards (ADR-0007). Used by the web dashboard
 * and by GET /api/v1/kpis/summary.
 */
class DashboardKpis
{
    public function __construct(private User $user) {}

    public static function for(User $user): self
    {
        return new self($user);
    }

    private function receipts()
    {
        return DistributionRecipient::query()
            ->join('distributions', 'distributions.id', '=', 'distribution_recipients.distribution_id')
            ->join('projects', 'projects.id', '=', 'distributions.project_id')
            ->join('households', 'households.id', '=', 'distribution_recipients.household_id')
            ->whereIn('projects.office_id', $this->user->projectOfficeIds())
            ->whereIn('households.office_id', $this->user->visibleOfficeIds());
    }

    public function summary(): array
    {
        $households = Household::visibleTo($this->user)->where('status', 'active');
        $received = $this->receipts()->where('distribution_recipients.status', RecipientStatus::Received->value);
        $closedOrRunning = $this->receipts()->whereIn('distributions.status', ['in_progress', 'closed']);

        $listed = (clone $closedOrRunning)->count();
        $got = (clone $closedOrRunning)->where('distribution_recipients.status', RecipientStatus::Received->value)->count();

        return [
            'active_projects' => Project::visibleTo($this->user)->where('status', ProjectStatus::Active)->count(),
            'households' => (clone $households)->count(),
            'individuals' => (int) (clone $households)->sum('size'),
            'eligible_households' => Enrolment::whereHas('project', fn ($q) => $q->visibleTo($this->user))
                ->whereHas('household', fn ($h) => $h->whereIn('office_id', $this->user->visibleOfficeIds()))
                ->where('status', EnrolmentStatus::Eligible)->distinct('household_id')->count('household_id'),
            'households_assisted' => (clone $received)->distinct('distribution_recipients.household_id')->count('distribution_recipients.household_id'),
            'food_parcels' => (int) (clone $received)->where('distributions.modality', 'food_parcel')->sum('distribution_recipients.quantity'),
            'hygiene_kits' => (int) (clone $received)->where('distributions.modality', 'hygiene_kit')->sum('distribution_recipients.quantity'),
            'cash' => (clone $received)->where('distributions.modality', 'cash')
                ->groupBy('distributions.currency')->selectRaw('distributions.currency as currency, sum(distribution_recipients.amount) as total')
                ->get()->map(fn ($r) => ['currency' => $r->currency, 'amount' => round((float) $r->total, 2)])->values(),
            'delivery_rate' => $listed ? round($got * 100 / $listed, 1) : null,
            'displaced_households' => (clone $households)->where('displacement_status', 'displaced')->count(),
            'households_in_tents' => (clone $households)->where('shelter_type', 'tent_camp')->count(),
            'distributions_closed' => Distribution::visibleTo($this->user)->where('status', 'closed')->count(),
        ];
    }

    /** Households assisted per month and modality (last 12 months). */
    public function monthly(): array
    {
        $month = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', distribution_recipients.received_at)"
            : "DATE_FORMAT(distribution_recipients.received_at, '%Y-%m')";

        $rows = $this->receipts()
            ->where('distribution_recipients.status', RecipientStatus::Received->value)
            ->where('distribution_recipients.received_at', '>=', now()->subMonths(11)->startOfMonth())
            ->selectRaw("{$month} as month, distributions.modality as modality, count(*) as total")
            ->groupBy('month', 'modality')->get();

        $months = collect(range(11, 0))->map(fn ($i) => now()->subMonths($i)->format('Y-m'));
        $series = [];
        foreach (['food_parcel', 'hygiene_kit', 'cash'] as $modality) {
            $series[] = [
                'modality' => $modality,
                'label' => __('modality.'.$modality),
                'data' => $months->map(fn ($m) => (int) ($rows->first(fn ($r) => $r->month === $m && $r->modality === $modality)->total ?? 0))->all(),
            ];
        }

        return ['months' => $months->all(), 'series' => $series];
    }

    /** Origin vs current location per governorate: shows where displacement moved people. */
    public function byGovernorate(): array
    {
        $base = Household::visibleTo($this->user)->where('status', 'active');
        $current = (clone $base)->selectRaw('current_governorate as g, count(*) as households, sum(size) as individuals')
            ->groupBy('current_governorate')->get()->keyBy('g');
        $origin = (clone $base)->selectRaw('governorate as g, count(*) as households')
            ->groupBy('governorate')->get()->keyBy('g');

        // Always north → south, including governorates with no households yet.
        return collect(array_keys(config('aid.governorates')))->map(fn ($g) => [
            'governorate' => $g,
            'label' => __('governorate.'.$g),
            'households' => (int) ($current[$g]->households ?? 0),
            'individuals' => (int) ($current[$g]->individuals ?? 0),
            'origin_households' => (int) ($origin[$g]->households ?? 0),
        ])->all();
    }

    /**
     * Feedback statistics: counts only, all sensitivities included,
     * so management sees trends without reading restricted content (BR-CFM-7).
     */
    public function feedback(): array
    {
        $cases = \App\Modules\Feedback\Models\FeedbackCase::query()->whereIn('office_id', $this->user->visibleOfficeIds());
        $closed = (clone $cases)->whereNotNull('resolved_at')->get(['created_at', 'resolved_at']);
        $byCategory = (clone $cases)->selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category');

        return [
            'open' => (clone $cases)->open()->count(),
            'overdue' => (clone $cases)->overdue()->count(),
            'last_30_days' => (clone $cases)->where('created_at', '>=', now()->subDays(30))->count(),
            'avg_resolution_days' => $closed->count() ? round($closed->avg(fn ($c) => $c->created_at->diffInHours($c->resolved_at) / 24), 1) : null,
            'on_time_rate' => $closed->count()
                ? round((clone $cases)->whereNotNull('resolved_at')->whereColumn('resolved_at', '<=', 'resolve_due_at')->count() * 100 / $closed->count(), 1)
                : null,
            'by_category' => collect(config('aid.feedback.categories'))->keys()
                ->map(fn ($c) => ['category' => $c, 'label' => __('category.'.$c), 'total' => (int) ($byCategory[$c] ?? 0)])
                ->filter(fn ($c) => $c['total'] > 0)->sortByDesc('total')->values()->all(),
        ];
    }

    public function projects(): array
    {
        return Project::visibleTo($this->user)->where('status', ProjectStatus::Active)
            ->withCount(['enrolments as eligible_count' => fn ($q) => $q->where('status', EnrolmentStatus::Eligible)
                ->whereHas('household', fn ($h) => $h->whereIn('office_id', $this->user->visibleOfficeIds()))])
            ->orderBy('code')->get()
            ->map(function ($p) {
                $assisted = DistributionRecipient::whereHas('distribution', fn ($d) => $d->where('project_id', $p->id))
                    ->whereHas('household', fn ($h) => $h->whereIn('office_id', $this->user->visibleOfficeIds()))
                    ->where('status', RecipientStatus::Received)->distinct('household_id')->count('household_id');

                return ['id' => $p->ulid, 'code' => $p->code, 'name' => $p->name, 'eligible' => $p->eligible_count, 'assisted' => $assisted,
                    'coverage' => $p->eligible_count ? round($assisted * 100 / $p->eligible_count) : 0];
            })->all();
    }
}
