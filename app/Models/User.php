<?php

namespace App\Models;

use App\Modules\Organisation\Models\Office;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'office_id', 'locale', 'is_active'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    private ?array $visibleOfficeIdsCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    /**
     * Scope (ADR-0003): a user sees their own office and every office below it.
     * A user at HQ therefore sees the whole organisation.
     */
    public function visibleOfficeIds(): array
    {
        if ($this->visibleOfficeIdsCache !== null) {
            return $this->visibleOfficeIdsCache;
        }
        if (! $this->office_id) {
            return $this->visibleOfficeIdsCache = [];
        }

        return $this->visibleOfficeIdsCache = Office::descendantIdsOf($this->office_id);
    }

    /**
     * Projects are run by a country office for the whole country, so a field-office
     * user also sees projects of the offices above them (but not their siblings').
     */
    public function projectOfficeIds(): array
    {
        $ids = $this->visibleOfficeIds();
        $office = $this->office;
        while ($office?->parent_id) {
            $ids[] = $office->parent_id;
            $office = $office->parent;
        }

        return array_values(array_unique($ids));
    }

    public function canSeeProjectOffice(?int $officeId): bool
    {
        return $officeId !== null && in_array($officeId, $this->projectOfficeIds(), true);
    }

    public function canSeeOffice(?int $officeId): bool
    {
        return $officeId !== null && in_array($officeId, $this->visibleOfficeIds(), true);
    }

    /**
     * Effective permission for this request: the role permission, further limited
     * by the API token's abilities when the request comes with a token (FR-API-3).
     */
    public function allows(string $permission, ?string $ability = null): bool
    {
        if ($this->is_active === false || ! $this->can($permission)) {
            return false;
        }
        $token = $this->currentAccessToken();
        if ($ability && $token && method_exists($token, 'can')) {
            return $token->can($ability);
        }

        return true;
    }
}
