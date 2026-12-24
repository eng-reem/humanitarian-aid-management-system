<?php

namespace App\Modules\Distributions\Models;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Casts\EncryptedData;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Distributions\Enums\RecipientStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DistributionRecipient extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $hidden = ['redemption_code', 'redemption_code_index'];

    protected $casts = [
        'status' => RecipientStatus::class,
        'redemption_code' => EncryptedData::class,
        'received_at' => 'datetime',
        'amount' => 'decimal:2',
    ];

    public function distribution(): BelongsTo
    {
        return $this->belongsTo(Distribution::class);
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** Codes are printed as XXXX-XXXX for readability. */
    public static function formatCode(string $code): string
    {
        return implode('-', str_split($code, 4));
    }
}
