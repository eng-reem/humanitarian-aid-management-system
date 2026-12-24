<?php

namespace App\Modules\Feedback\Models;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Casts\EncryptedData;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Feedback\Enums\FeedbackStatus;
use App\Modules\Organisation\Models\Office;
use App\Modules\Programmes\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A feedback or complaint case. Three sensitivity levels (doc 07 §5.3):
 * normal and sensitive cases follow office scope + permission; restricted
 * cases (SEA, fraud) are visible ONLY with feedback.restricted.view, even to admins.
 */
class FeedbackCase extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $hidden = ['complainant_name', 'complainant_phone', 'description', 'resolution'];

    protected $casts = [
        'status' => FeedbackStatus::class,
        'anonymous' => 'boolean',
        'complainant_informed' => 'boolean',
        'complainant_name' => EncryptedData::class,
        'complainant_phone' => EncryptedData::class,
        'description' => EncryptedData::class,
        'resolution' => EncryptedData::class,
        'acknowledge_due_at' => 'datetime',
        'resolve_due_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public const VIEW_PERMISSION = [
        'normal' => 'feedback.view',
        'sensitive' => 'feedback.sensitive.view',
        'restricted' => 'feedback.restricted.view',
    ];

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function concerned(): BelongsTo
    {
        return $this->belongsTo(User::class, 'concerned_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(FeedbackUpdate::class)->orderBy('id');
    }

    /** Sensitivity levels a user may read (in scope). */
    public static function levelsFor(User $user): array
    {
        return array_keys(array_filter(self::VIEW_PERMISSION, fn ($permission) => $user->can($permission)));
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $levels = self::levelsFor($user);

        return $query->whereIn('office_id', $user->visibleOfficeIds())
            ->where(fn ($q) => $q->whereIn('sensitivity', $levels ?: ['-'])
                // The assignee of a normal/sensitive case sees it; restricted needs the permission in every case.
                ->orWhere(fn ($a) => $a->where('sensitivity', '!=', 'restricted')
                    ->where(fn ($o) => $o->where('assigned_to', $user->id)->orWhere('created_by', $user->id))));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', FeedbackStatus::openValues());
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->where('resolve_due_at', '<', now());
    }

    public function canBeSeenBy(User $user): bool
    {
        if (! $user->canSeeOffice($this->office_id)) {
            return false;
        }
        if ($user->can(self::VIEW_PERMISSION[$this->sensitivity])) {
            return true;
        }

        // Assignee and the staff member who logged it; never for restricted cases.
        return $this->sensitivity !== 'restricted' && in_array($user->id, [$this->assigned_to, $this->created_by], true);
    }

    public function canBeManagedBy(User $user): bool
    {
        if (! $this->canBeSeenBy($user)) {
            return false;
        }

        return $this->sensitivity === 'restricted'
            ? $user->can('feedback.restricted.manage')
            : $user->can('feedback.manage') || $this->assigned_to === $user->id;
    }

    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->resolve_due_at?->isPast();
    }

    public function isAcknowledgementLate(): bool
    {
        $done = $this->acknowledged_at ?? ($this->status === FeedbackStatus::Received ? now() : null);

        return $done !== null && $this->acknowledge_due_at !== null && $done->gt($this->acknowledge_due_at);
    }

    /** Adds working days, skipping the configured weekend (CFM-R5). */
    public static function addWorkingDays(Carbon $from, int $days): Carbon
    {
        $weekend = config('aid.feedback.weekend', [5]);
        $date = $from->copy();
        while ($days > 0) {
            $date->addDay();
            if (! in_array($date->dayOfWeek, $weekend, true)) {
                $days--;
            }
        }

        return $date;
    }
}
