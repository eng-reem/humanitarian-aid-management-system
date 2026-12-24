<?php

namespace App\Modules\Beneficiaries\Models;

use App\Modules\Core\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person in a household. Leaving is recorded (date and reason); the row is kept. */
class HouseholdMember extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $casts = [
        'is_head' => 'boolean',
        'disability' => 'boolean',
        'chronic_illness' => 'boolean',
        'pregnant_or_lactating' => 'boolean',
        'left_at' => 'date',
    ];

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('left_at');
    }

    /** Age this year; birth years are often estimates in the field. */
    public function age(): int
    {
        return max(0, now()->year - $this->birth_year);
    }
}
