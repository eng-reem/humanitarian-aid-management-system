<?php

namespace App\Modules\DataQuality\Models;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DuplicateCandidate extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['reasons' => 'array', 'decided_at' => 'datetime'];

    public function householdA(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_a_id');
    }

    public function householdB(): BelongsTo
    {
        return $this->belongsTo(Household::class, 'household_b_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** A reviewer must be able to see BOTH households. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $offices = $user->visibleOfficeIds();

        return $query->whereHas('householdA', fn ($h) => $h->whereIn('office_id', $offices))
            ->whereHas('householdB', fn ($h) => $h->whereIn('office_id', $offices));
    }
}
