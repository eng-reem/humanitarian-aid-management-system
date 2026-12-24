<?php

namespace App\Modules\Monitoring\Models;

use App\Models\User;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Distributions\Models\Distribution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PdmSurvey extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $casts = ['due_date' => 'date', 'closed_at' => 'datetime'];

    public function distribution(): BelongsTo
    {
        return $this->belongsTo(Distribution::class);
    }

    public function interviews(): HasMany
    {
        return $this->hasMany(PdmInterview::class, 'survey_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
