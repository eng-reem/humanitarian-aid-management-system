<?php

namespace App\Modules\Beneficiaries\Models;

use App\Models\User;
use App\Modules\Core\Casts\EncryptedData;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Core\Support\BlindIndex;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Organisation\Models\Office;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Household extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid', 'phone_index', 'national_id_index'];

    protected $hidden = ['phone', 'national_id', 'phone_index', 'national_id_index'];

    protected $casts = [
        'phone' => EncryptedData::class,
        'national_id' => EncryptedData::class,
        'consent_given_at' => 'datetime',
        'displaced_since' => 'date',
        'anonymised_at' => 'datetime',
        'members_recorded' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Keep the blind indexes in step with the encrypted values.
        static::saving(function (Household $household) {
            // A household that is not displaced lives at its place of origin.
            if (($household->displacement_status ?? 'resident') === 'resident') {
                $household->displacement_status = 'resident';
                $household->current_governorate = $household->governorate;
                $household->current_locality = $household->district;
                $household->shelter_type ??= 'own_home';
                $household->displaced_since = null;
            }
            if ($household->isDirty('phone')) {
                $household->phone_index = app(BlindIndex::class)->hash('ben.phone', BlindIndex::normalisePhone($household->phone));
            }
            if ($household->isDirty('national_id')) {
                $household->national_id_index = app(BlindIndex::class)->hash('ben.national_id', BlindIndex::normaliseId($household->national_id));
                $household->coordination_hash = \App\Modules\Coordination\Support\CoordinationHash::of($household->national_id);
            }
        });
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /** Everyone who is or was in the household; ->active() for those living in it now. */
    public function members(): HasMany
    {
        return $this->hasMany(HouseholdMember::class)->orderByDesc('is_head')->orderBy('birth_year')->orderBy('id');
    }

    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(DistributionRecipient::class);
    }

    public function isDisplaced(): bool
    {
        return $this->displacement_status === 'displaced';
    }

    /** Governorates a household can currently live in (origin may be any). */
    public static function accessibleGovernorates(): array
    {
        return array_values(array_diff(array_keys(config('aid.governorates')), config('aid.inaccessible_governorates', [])));
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereIn('office_id', $user->visibleOfficeIds());
    }

    /** Simple, transparent vulnerability score (0–100) used for prioritisation. */
    public static function scoreFor(array $d): int
    {
        $score = ($d['head_gender'] ?? null) === 'f' ? 15 : 0;
        $score += min(($d['children_under_5'] ?? 0) * 8, 24);
        $score += min(($d['elderly'] ?? 0) * 8, 16);
        $score += min(($d['disabled_members'] ?? 0) * 12, 24);
        $score += ($d['size'] ?? 0) >= 7 ? 11 : 0;
        $score += (now()->year - ($d['head_birth_year'] ?? now()->year)) >= 60 ? 10 : 0;
        $score += ($d['displacement_status'] ?? null) === 'displaced' ? 10 : 0;
        $score += in_array($d['shelter_type'] ?? null, ['tent_camp', 'collective_centre'], true) ? 5 : 0;

        return min($score, 100);
    }
}
