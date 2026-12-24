<?php

namespace App\Modules\Distributions\Models;

use App\Models\User;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Distributions\Enums\Modality;
use App\Modules\Programmes\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Distribution extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    /** Human-readable target area, or null when the round serves the whole project. */
    public function targetAreaLabel(): ?string
    {
        if (! $this->target_governorate) {
            return null;
        }
        $label = __('governorate.'.$this->target_governorate);

        return $this->target_localities
            ? $label.': '.collect($this->target_localities)->map(fn ($l) => __('locality.'.$l))->join('، ')
            : $label;
    }

    /** Listed households that no longer live in the target area (moved since the list was made). */
    public function movedAwayCount(): int
    {
        if (! $this->target_governorate) {
            return 0;
        }

        return $this->recipients()->where('status', 'listed')->whereHas('household', fn ($h) => $h
            ->where(fn ($q) => $q->where('current_governorate', '!=', $this->target_governorate)
                ->when($this->target_localities, fn ($w) => $w->orWhereNotIn('current_locality', $this->target_localities))))->count();
    }

    protected $casts = [
        'modality' => Modality::class,
        'status' => DistributionStatus::class,
        'planned_date' => 'date',
        'codes_expire_at' => 'date',
        'target_localities' => 'array',
        'started_at' => 'datetime',
        'closed_at' => 'datetime',
        'cash_amount' => 'decimal:2',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Inventory\Models\Warehouse::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(DistributionRecipient::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('project', fn ($q) => $q->visibleTo($user));
    }
}
