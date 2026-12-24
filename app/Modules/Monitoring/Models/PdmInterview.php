<?php

namespace App\Modules\Monitoring\Models;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Casts\EncryptedData;
use App\Modules\Core\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PdmInterview extends Model
{
    use HasPublicUlid;

    /** Question => allowed coded answers. Keep it short: 5 minutes on the phone. */
    public const QUESTIONS = [
        'received_full' => ['full', 'partial', 'none'],
        'quality' => ['1', '2', '3', '4', '5'],
        'waiting_time' => ['under_1h', '1_3h', 'over_3h'],
        'safe_travel' => ['yes', 'no'],
        'informed_by' => ['sms', 'community', 'staff', 'other'],
        'asked_to_pay' => ['yes', 'no'],
        'knows_how_to_complain' => ['yes', 'no'],
        'satisfaction' => ['1', '2', '3', '4', '5'],
    ];

    protected $guarded = ['id', 'ulid'];

    protected $hidden = ['comment'];

    protected $casts = ['answers' => 'array', 'comment' => EncryptedData::class, 'completed_at' => 'datetime'];

    public function survey(): BelongsTo
    {
        return $this->belongsTo(PdmSurvey::class, 'survey_id');
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }
}
