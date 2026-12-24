<?php

namespace App\Modules\DataQuality\Actions;

use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Support\Audit;
use App\Modules\DataQuality\Models\DuplicateCandidate;
use App\Modules\DataQuality\Support\ArabicName;

/**
 * Finds households that may be the same family registered twice, across ALL offices:
 * a displaced family often registers again where it moved to.
 * Matching: same national ID (60), same phone (40), same normalised name with
 * birth year within one year (30). Pairs already reviewed are never raised again.
 */
class DetectDuplicates
{
    public const WEIGHTS = ['national_id' => 60, 'phone' => 40, 'name' => 30];

    public function run(): int
    {
        $households = Household::query()->where('status', 'active')
            ->get(['id', 'head_name', 'head_birth_year', 'phone_index', 'national_id_index']);

        $pairs = [];
        $add = function ($group, string $reason) use (&$pairs) {
            $ids = $group->pluck('id')->sort()->values();
            for ($i = 0; $i < $ids->count(); $i++) {
                for ($j = $i + 1; $j < $ids->count(); $j++) {
                    $pairs[$ids[$i].'-'.$ids[$j]][$reason] = true;
                }
            }
        };

        $households->whereNotNull('phone_index')->groupBy('phone_index')->filter(fn ($g) => $g->count() > 1)->each(fn ($g) => $add($g, 'phone'));
        $households->whereNotNull('national_id_index')->groupBy('national_id_index')->filter(fn ($g) => $g->count() > 1)->each(fn ($g) => $add($g, 'national_id'));
        $households->groupBy(fn ($h) => ArabicName::shortKey($h->head_name))->filter(fn ($g) => $g->count() > 1)
            ->each(function ($group) use ($add) {
                // Same name only counts when the birth years are close.
                foreach ($group as $h) {
                    $close = $group->filter(fn ($o) => abs($o->head_birth_year - $h->head_birth_year) <= 1);
                    if ($close->count() > 1) {
                        $add($close, 'name');
                    }
                }
            });

        $existing = DuplicateCandidate::query()->get(['household_a_id', 'household_b_id'])
            ->mapWithKeys(fn ($c) => [$c->household_a_id.'-'.$c->household_b_id => true]);
        $new = 0;
        foreach ($pairs as $key => $reasons) {
            if (isset($existing[$key])) {
                continue;
            }
            [$a, $b] = array_map('intval', explode('-', $key));
            $reasons = array_keys($reasons);
            DuplicateCandidate::create([
                'household_a_id' => $a, 'household_b_id' => $b, 'reasons' => $reasons,
                'score' => min(100, array_sum(array_map(fn ($r) => self::WEIGHTS[$r], $reasons))),
                'status' => 'pending',
            ]);
            $new++;
        }
        Audit::record('data_quality.duplicates_scanned', null, ['households' => $households->count(), 'new_candidates' => $new]);
        if ($new) {
            \App\Modules\Core\Support\Alerts::send(\App\Modules\Core\Support\Alerts::usersWith('data_quality.review'), 'duplicates_found', ['count' => $new], '/data-quality/duplicates');
        }

        return $new;
    }
}
