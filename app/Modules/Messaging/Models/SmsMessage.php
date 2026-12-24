<?php

namespace App\Modules\Messaging\Models;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Casts\EncryptedData;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Distributions\Models\Distribution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SmsMessage extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $hidden = ['phone', 'body'];

    protected $casts = [
        'phone' => EncryptedData::class,
        'body' => EncryptedData::class,
        'sent_at' => 'datetime',
    ];

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function distribution(): BelongsTo
    {
        return $this->belongsTo(Distribution::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
