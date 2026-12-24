<?php

namespace App\Modules\Feedback\Models;

use App\Models\User;
use App\Modules\Core\Casts\EncryptedData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in a case timeline: status change, assignment, referral or note. */
class FeedbackUpdate extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['body' => EncryptedData::class];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
