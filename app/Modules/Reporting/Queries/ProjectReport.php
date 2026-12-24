<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Feedback\Models\FeedbackCase;
use App\Modules\Programmes\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Donor-style results report for one project and period: who was reached
 * (disaggregated by sex of head, age, disability, displacement), what was delivered,
 * where, and how feedback was handled. Aggregates only, limited to the user's scope.
 */
class ProjectReport
{
    public static function build(Project $project, User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $offices = $user->visibleOfficeIds();

        // Households that received anything from this project in the period.
        $received = DistributionRecipient::query()
            ->join('distributions', 'distributions.id', '=', 'distribution_recipients.distribution_id')
            ->join('households', 'households.id', '=', 'distribution_recipients.household_id')
            ->where('distributions.project_id', $project->id)
            ->where('distribution_recipients.status', 'received')
            ->whereBetween('distribution_recipients.received_at', [$from->startOfDay(), $to->endOfDay()])
            ->whereIn('households.office_id', $offices);

        $reachedIds = (clone $received)->distinct()->pluck('households.id');
        $hh = DB::table('households')->whereIn('id', $reachedIds);

        $reach = (clone $hh)->selectRaw("count(*) as households, coalesce(sum(size),0) as individuals, coalesce(sum(females),0) as females, coalesce(sum(males),0) as males,
            sum(case when head_gender = 'f' then 1 else 0 end) as female_headed,
            coalesce(sum(children_under_5),0) as children_under_5, coalesce(sum(elderly),0) as elderly, coalesce(sum(disabled_members),0) as disabled,
            sum(case when disabled_members > 0 then 1 else 0 end) as households_with_disability,
            sum(case when displacement_status = 'displaced' then 1 else 0 end) as displaced,
            sum(case when shelter_type in ('tent_camp','collective_centre') then 1 else 0 end) as in_tents_or_centres")->first();

        $byModality = (clone $received)->selectRaw('distributions.modality as modality, count(*) as deliveries, count(distinct households.id) as households,
            coalesce(sum(distribution_recipients.quantity),0) as items, coalesce(sum(distribution_recipients.amount),0) as cash')
            ->groupBy('distributions.modality')->get()
            ->map(fn ($r) => ['modality' => $r->modality, 'label' => __('modality.'.$r->modality), 'deliveries' => (int) $r->deliveries,
                'households' => (int) $r->households, 'items' => (int) $r->items, 'cash' => (float) $r->cash]);

        $byGovernorate = (clone $hh)->selectRaw('current_governorate as g, count(*) as households, sum(size) as individuals')
            ->groupBy('current_governorate')->orderByDesc('households')->get()
            ->map(fn ($r) => ['label' => __('governorate.'.$r->g), 'households' => (int) $r->households, 'individuals' => (int) $r->individuals]);

        $driver = DB::connection()->getDriverName();
        $month = $driver === 'sqlite' ? "strftime('%Y-%m', distribution_recipients.received_at)" : "DATE_FORMAT(distribution_recipients.received_at, '%Y-%m')";
        $byMonth = (clone $received)->selectRaw("{$month} as month, count(*) as deliveries, count(distinct households.id) as households")
            ->groupBy('month')->orderBy('month')->get()->map(fn ($r) => ['month' => $r->month, 'deliveries' => (int) $r->deliveries, 'households' => (int) $r->households]);

        $distributions = Distribution::where('project_id', $project->id)
            ->whereDate('planned_date', '>=', $from->toDateString())->whereDate('planned_date', '<=', $to->toDateString())
            ->withCount([
                'recipients as listed' => fn ($q) => $q->whereHas('household', fn ($h) => $h->whereIn('office_id', $offices)),
                'recipients as received' => fn ($q) => $q->where('status', 'received')->whereHas('household', fn ($h) => $h->whereIn('office_id', $offices)),
            ])->orderBy('planned_date')->get()
            ->map(fn (Distribution $d) => ['code' => $d->code, 'title' => $d->title, 'modality' => __('modality.'.$d->modality->value),
                'date' => $d->planned_date->toDateString(), 'status' => $d->status->value, 'status_label' => __('dstatus.'.$d->status->value),
                'listed' => $d->listed, 'received' => $d->received, 'rate' => $d->listed ? (int) round($d->received * 100 / $d->listed) : null]);

        // Feedback: counts only. Restricted cases are reported as one number with no breakdown.
        $cases = FeedbackCase::where('project_id', $project->id)->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->whereIn('office_id', $user->projectOfficeIds());
        $resolved = (clone $cases)->whereNotNull('resolved_at');
        $feedback = [
            'received' => (clone $cases)->count(),
            'resolved' => (clone $resolved)->count(),
            'on_time_rate' => ($n = (clone $resolved)->count()) ? round((clone $resolved)->whereColumn('resolved_at', '<=', 'resolve_due_at')->count() * 100 / $n) : null,
            'restricted' => (clone $cases)->where('sensitivity', 'restricted')->count(),
            'by_category' => (clone $cases)->where('sensitivity', '!=', 'restricted')->selectRaw('category, count(*) as total')->groupBy('category')
                ->orderByDesc('total')->get()->map(fn ($r) => ['label' => __('category.'.$r->category), 'total' => (int) $r->total]),
        ];

        // Follow-up calls on this project's rounds in the period.
        $pdm = \App\Modules\Monitoring\Queries\SurveyResults::from(\App\Modules\Monitoring\Models\PdmInterview::query()
            ->whereHas('survey.distribution', fn ($d) => $d->where('project_id', $project->id)
                ->whereDate('planned_date', '>=', $from->toDateString())->whereDate('planned_date', '<=', $to->toDateString()))
            ->whereHas('household', fn ($h) => $h->whereIn('office_id', $offices)));

        $cash = (float) $byModality->sum('cash');

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'reach' => array_map('intval', (array) $reach),
            'by_modality' => $byModality->values(),
            'by_governorate' => $byGovernorate->values(),
            'by_month' => $byMonth->values(),
            'distributions' => $distributions->values(),
            'feedback' => $feedback,
            'pdm' => collect($pdm)->except('spread')->all(),
            'budget' => ['budget' => (float) $project->budget, 'cash_delivered' => $cash, 'cash_share' => $project->budget > 0 ? round($cash * 100 / $project->budget, 1) : null],
            'targets' => \App\Modules\Programmes\Queries\ProjectIndicators::for($project),
            'elapsed' => \App\Modules\Programmes\Queries\ProjectIndicators::elapsedShare($project),
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
