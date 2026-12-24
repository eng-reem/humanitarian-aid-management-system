<?php

namespace App\Modules\Beneficiaries\Models;

use App\Models\User;
use App\Modules\Beneficiaries\Enums\EnrolmentStatus;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Programmes\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Enrolment extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $casts = ['status' => EnrolmentStatus::class, 'verified_at' => 'datetime', 'decided_at' => 'datetime'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
