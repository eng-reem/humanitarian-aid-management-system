<?php

namespace App\Modules\Programmes\Queries;

use App\Modules\Feedback\Models\FeedbackCase;
use App\Modules\Monitoring\Models\PdmInterview;
use App\Modules\Monitoring\Queries\SurveyResults;
use App\Modules\Programmes\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Progress against a project's targets, from the start of the project to today, across all
 * its offices (targets are project-wide). Only aggregates leave this class.
 *
 * Count indicators are compared with how much of the project's time has passed, so a project
 * halfway through its dates with 30% of its target is "behind". Percentage indicators are
 * simply met or not met.
 */
class ProjectIndicators
{
    public static function for(Project $project): array
    {
        $targets = $project->targets()->get()->keyBy('indicator');
        if ($targets->isEmpty()) {
            return [];
        }
        $actual = self::actuals($project);
        $elapsed = self::elapsedShare($project);

        return collect(config('aid.indicators'))
            ->filter(fn ($def, $key) => $targets->has($key))
            ->map(function ($def, $key) use ($targets, $actual, $elapsed) {
                $target = (float) $targets[$key]->target;
                $value = $actual[$key];
                if ($def['type'] === 'percent') {
                    $status = $value === null ? 'no_data' : ($value >= $target ? 'met' : 'below');
                    $progress = $value === null || $target <= 0 ? null : min(100, round($value * 100 / $target));
                } else {
                    $progress = $target > 0 ? round($value * 100 / $target, 1) : null;
                    $status = match (true) {
                        $progress !== null && $progress >= 100 => 'achieved',
                        $progress !== null && $progress + 10 >= $elapsed => 'on_track',
                        default => 'behind',
                    };
                }

                return ['indicator' => $key, 'label' => __("indicator.{$key}"), 'type' => $def['type'], 'unit' => $def['unit'] ?? null,
                    'target' => $target, 'actual' => $value, 'progress' => $progress, 'status' => $status];
            })->values()->all();
    }

    /** Share of the project's planned duration that has passed (0–100). */
    public static function elapsedShare(Project $project): float
    {
        $total = max(1, $project->start_date->diffInDays($project->end_date));

        return round(max(0, min(100, $project->start_date->diffInDays(now(), false) * 100 / $total)), 1);
    }

    private static function actuals(Project $project): array
    {
        $received = DB::table('distribution_recipients as r')
            ->join('distributions as d', 'd.id', '=', 'r.distribution_id')
            ->where('d.project_id', $project->id)->where('r.status', 'received');
        $households = DB::table('households')->whereIn('id', (clone $received)->select('r.household_id'));
        $reach = (clone $households)->selectRaw("count(*) as households, coalesce(sum(size),0) as individuals,
            sum(case when head_gender = 'f' then 1 else 0 end) as female_headed")->first();
        $items = (clone $received)->selectRaw('d.modality, coalesce(sum(r.quantity),0) as items, coalesce(sum(r.amount),0) as cash')
            ->groupBy('d.modality')->get()->keyBy('modality');

        $pdm = SurveyResults::from(PdmInterview::query()->whereHas('survey.distribution', fn ($d) => $d->where('project_id', $project->id)));
        $resolved = FeedbackCase::where('project_id', $project->id)->whereNotNull('resolved_at');
        $resolvedCount = (clone $resolved)->count();

        return [
            'households_reached' => (int) $reach->households,
            'individuals_reached' => (int) $reach->individuals,
            'female_headed_reached' => (int) $reach->female_headed,
            'food_parcels_delivered' => (int) ($items['food_parcel']->items ?? 0),
            'hygiene_kits_delivered' => (int) ($items['hygiene_kit']->items ?? 0),
            'cash_disbursed' => (float) ($items['cash']->cash ?? 0),
            'received_full_rate' => $pdm['completed'] ? (float) $pdm['received_full'] : null,
            'satisfied_rate' => $pdm['completed'] ? self::satisfiedRate($project) : null,
            'complaints_on_time_rate' => $resolvedCount ? round((clone $resolved)->whereColumn('resolved_at', '<=', 'resolve_due_at')->count() * 100 / $resolvedCount, 1) : null,
        ];
    }

    /** Share of interviewed households answering 4 or 5 out of 5. */
    private static function satisfiedRate(Project $project): ?float
    {
        $answers = PdmInterview::where('status', 'completed')->whereHas('survey.distribution', fn ($d) => $d->where('project_id', $project->id))
            ->pluck('answers')->map(fn ($a) => (int) ($a['satisfaction'] ?? 0))->filter();

        return $answers->isEmpty() ? null : round($answers->filter(fn ($s) => $s >= 4)->count() * 100 / $answers->count(), 1);
    }
}
