<?php

namespace App\Modules\Programmes\Models;

use App\Models\User;
use App\Modules\Core\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A report the grant agreement requires (narrative, financial or both), with its deadline. */
class GrantReport extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $casts = ['due_date' => 'date', 'submitted_at' => 'datetime'];

    public function grant(): BelongsTo
    {
        return $this->belongsTo(Grant::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function state(): string
    {
        return match (true) {
            $this->submitted_at !== null => 'submitted',
            $this->due_date->lt(today()) => 'overdue',
            $this->due_date->lte(today()->addDays(14)) => 'due_soon',
            default => 'upcoming',
        };
    }
}
