<?php

namespace App\Modules\Programmes\Models;

use App\Models\User;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Organisation\Models\Office;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Grant extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $casts = [
        'amount' => 'decimal:2',
        'exchange_rate' => 'decimal:6',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function donor(): BelongsTo
    {
        return $this->belongsTo(Donor::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(GrantAllocation::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(GrantReport::class)->orderBy('due_date');
    }

    /** Doc 07 §4: the managing office is in scope, or the grant funds a project in scope. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q->whereIn('office_id', $user->visibleOfficeIds())
            ->orWhereHas('allocations.project', fn ($p) => $p->visibleTo($user)));
    }

    public function allocated(): float
    {
        return (float) $this->allocations()->sum('amount');
    }

    public function toShekels(float $amount): float
    {
        return round($amount * (float) $this->exchange_rate, 2);
    }
}
