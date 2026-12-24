<?php

namespace App\Modules\Programmes\Queries;

use App\Models\User;
use App\Modules\Programmes\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/** The project list query, shared by the web page and GET /api/v1/projects. */
class ProjectIndexQuery
{
    public const SORTS = ['code', 'name', 'start_date', 'end_date', 'status', 'created_at'];

    public static function for(User $user, array $filters = [], ?string $sort = null): Builder
    {
        $query = Project::query()->visibleTo($user)->with(['office', 'allocations.grant.donor'])->withCount(['enrolments', 'distributions']);

        if ($search = $filters['search'] ?? null) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
        }
        foreach (['status', 'sector', 'office_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        // FR-PRG-12: projects funded by a donor (public id).
        if ($donor = $filters['donor'] ?? null) {
            $query->whereHas('allocations.grant.donor', fn ($d) => $d->where('ulid', $donor));
        }

        $sort = $sort ?: '-created_at';
        $column = ltrim($sort, '-');
        if (! in_array($column, self::SORTS, true)) {
            abort(400, "Unknown sort field: {$column}");
        }

        return $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');
    }
}
