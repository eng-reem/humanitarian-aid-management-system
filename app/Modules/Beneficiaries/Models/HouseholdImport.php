<?php

namespace App\Modules\Beneficiaries\Models;

use App\Models\User;
use App\Modules\Core\Casts\EncryptedData;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Organisation\Models\Office;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HouseholdImport extends Model
{
    use HasPublicUlid;

    /** A checked file must be imported within this many hours, or checked again. */
    public const TTL_HOURS = 24;

    protected $guarded = ['id', 'ulid'];

    protected $hidden = ['payload'];

    protected $casts = ['issues' => 'array', 'payload' => EncryptedData::class, 'finished_at' => 'datetime'];

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'checked' && $this->created_at->gt(now()->subHours(self::TTL_HOURS));
    }

    public function rows(): array
    {
        return $this->payload ? json_decode($this->payload, true) : [];
    }
}
