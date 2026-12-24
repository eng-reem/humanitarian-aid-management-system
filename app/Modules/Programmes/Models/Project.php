<?php

namespace App\Modules\Programmes\Models;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Enrolment;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Organisation\Models\Office;
use App\Modules\Programmes\Enums\ProjectStatus;
use App\Modules\Programmes\Enums\Sector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $casts = [
        'status' => ProjectStatus::class,
        'sector' => Sector::class,
        'start_date' => 'date',
        'end_date' => 'date',
        'budget' => 'decimal:2',
    ];

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /** Grants funding this project (amounts in each grant's currency). */
    public function allocations(): HasMany
    {
        return $this->hasMany(GrantAllocation::class);
    }

    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }

    public function distributions(): HasMany
    {
        return $this->hasMany(Distribution::class);
    }

    /** Only projects whose office is within the user's scope. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereIn('office_id', $user->projectOfficeIds());
    }

    public function targets(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProjectTarget::class);
    }
}
