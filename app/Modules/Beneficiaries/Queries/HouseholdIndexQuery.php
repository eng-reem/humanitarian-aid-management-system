<?php

namespace App\Modules\Beneficiaries\Queries;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Support\BlindIndex;
use Illuminate\Database\Eloquent\Builder;

class HouseholdIndexQuery
{
    public const SORTS = ['reference', 'vulnerability_score', 'size', 'created_at'];

    public static function for(User $user, array $filters = [], ?string $sort = null): Builder
    {
        $query = Household::query()->visibleTo($user)->with('office');

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            // Exact match on phone / national ID through the blind index; partial match on reference.
            $index = app(BlindIndex::class);
            $query->where(function ($q) use ($search, $index, $user) {
                $q->where('reference', 'like', "%{$search}%")
                    ->orWhere('phone_index', $index->hash('ben.phone', BlindIndex::normalisePhone($search)))
                    ->orWhere('national_id_index', $index->hash('ben.national_id', BlindIndex::normaliseId($search)));
                if ($user->can('beneficiaries.pii.view')) {
                    $q->orWhere('head_name', 'like', "%{$search}%");
                }
            });
        }
        // "governorate" filters on where the household lives NOW; "origin" on where it came from.
        if (! empty($filters['governorate'])) {
            $query->where('current_governorate', $filters['governorate']);
        }
        if (! empty($filters['origin'])) {
            $query->where('governorate', $filters['origin']);
        }
        // Data-quality drill-down from /data-quality.
        match ($filters['issue'] ?? null) {
            'missing_phone' => $query->whereNull('phone_index'),
            'missing_id' => $query->whereNull('national_id_index'),
            'size_mismatch' => $query->whereNotNull('females')->whereNotNull('males')->whereRaw('females + males <> size'),
            'no_shelter' => $query->where('displacement_status', 'displaced')->whereNull('shelter_type'),
            'no_member_list' => $query->where('members_recorded', false)->where('status', 'active'),
            default => null,
        };
        if (! empty($filters['displacement'])) {
            $query->where('displacement_status', $filters['displacement']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['min_score'])) {
            $query->where('vulnerability_score', '>=', (int) $filters['min_score']);
        }

        $sort = $sort ?: '-created_at';
        $column = ltrim($sort, '-');
        abort_unless(in_array($column, self::SORTS, true), 400, "Unknown sort field: {$column}");

        return $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');
    }
}
