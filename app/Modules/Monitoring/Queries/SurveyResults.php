<?php

namespace App\Modules\Monitoring\Queries;

use App\Modules\Monitoring\Models\PdmInterview;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/** Aggregated PDM answers. Counts and shares only. */
class SurveyResults
{
    public static function from(Builder|Relation $interviews): array
    {
        return self::fromCollection((clone $interviews)->get(['status', 'answers']));
    }

    /** Same, from interviews already loaded (lists load many surveys' interviews at once). */
    public static function fromCollection(\Illuminate\Support\Collection $all): array
    {
        $done = $all->where('status', 'completed');
        $n = $done->count();
        $share = fn (string $q, string $v) => $n ? round($done->filter(fn ($i) => ($i->answers[$q] ?? null) === $v)->count() * 100 / $n) : null;
        $avg = fn (string $q) => $n ? round($done->avg(fn ($i) => (int) ($i->answers[$q] ?? 0)), 1) : null;
        $spread = fn (string $q) => collect(PdmInterview::QUESTIONS[$q])->mapWithKeys(fn ($v) => [$v => $done->filter(fn ($i) => ($i->answers[$q] ?? null) === $v)->count()]);

        return [
            'sampled' => $all->count(),
            'completed' => $n,
            'pending' => $all->where('status', 'pending')->count(),
            'unreachable' => $all->where('status', 'unreachable')->count(),
            'refused' => $all->where('status', 'refused')->count(),
            'response_rate' => $all->count() ? round($n * 100 / $all->count()) : null,
            'received_full' => $share('received_full', 'full'),
            'satisfaction' => $avg('satisfaction'),
            'quality' => $avg('quality'),
            'safe_travel' => $share('safe_travel', 'yes'),
            'knows_how_to_complain' => $share('knows_how_to_complain', 'yes'),
            'asked_to_pay' => $done->filter(fn ($i) => ($i->answers['asked_to_pay'] ?? null) === 'yes')->count(),
            'spread' => [
                'received_full' => $spread('received_full'),
                'waiting_time' => $spread('waiting_time'),
                'informed_by' => $spread('informed_by'),
                'satisfaction' => $spread('satisfaction'),
            ],
        ];
    }
}
