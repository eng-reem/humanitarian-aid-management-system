<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Distributions\Models\DistributionRecipient;

/**
 * Households per locality, by where they live NOW or where they came FROM.
 * Aggregated counts only: no household can be identified on the map.
 * Localities with fewer than MIN_COUNT households are suppressed.
 */
class MapData
{
    public const MIN_COUNT = 3;

    public static function for(User $user, string $by = 'current'): array
    {
        $column = $by === 'origin' ? 'district' : 'current_locality';
        $govColumn = $by === 'origin' ? 'governorate' : 'current_governorate';
        $households = Household::visibleTo($user)->where('status', 'active');

        $rows = (clone $households)->whereNotNull($column)
            ->selectRaw("{$column} as locality, {$govColumn} as governorate, count(*) as households, sum(size) as individuals,
                sum(case when displacement_status = 'displaced' then 1 else 0 end) as displaced,
                sum(case when shelter_type = 'tent_camp' then 1 else 0 end) as tents,
                sum(case when children_under_5 > 0 then 1 else 0 end) as with_children")
            ->groupBy($column, $govColumn)->get();

        $assisted = DistributionRecipient::query()->where('distribution_recipients.status', 'received')
            ->join('households', 'households.id', '=', 'distribution_recipients.household_id')
            ->whereIn('households.office_id', $user->visibleOfficeIds())->where('households.status', 'active')
            ->selectRaw("households.{$column} as locality, count(distinct households.id) as total")
            ->groupBy("households.{$column}")->pluck('total', 'locality');

        $coordinates = config('aid_geo.localities');

        return $rows->filter(fn ($r) => isset($coordinates[$r->locality]))->map(function ($r) use ($coordinates, $assisted) {
            $suppressed = $r->households < self::MIN_COUNT;

            return [
                'locality' => $r->locality,
                'label' => __('locality.'.$r->locality),
                'governorate' => __('governorate.'.$r->governorate),
                'lat' => $coordinates[$r->locality][0],
                'lng' => $coordinates[$r->locality][1],
                'households' => $suppressed ? null : (int) $r->households,
                'individuals' => $suppressed ? null : (int) $r->individuals,
                'displaced' => $suppressed ? null : (int) $r->displaced,
                'tents' => $suppressed ? null : (int) $r->tents,
                'with_children' => $suppressed ? null : (int) $r->with_children,
                'assisted_pct' => $suppressed ? null : round(((int) ($assisted[$r->locality] ?? 0)) * 100 / $r->households),
                'suppressed' => $suppressed,
            ];
        })->values()->all();
    }
}
