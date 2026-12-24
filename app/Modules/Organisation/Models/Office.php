<?php

namespace App\Modules\Organisation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Office extends Model
{
    protected $guarded = ['id'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function getNameAttribute(): string
    {
        return app()->getLocale() === 'ar' ? $this->name_ar : $this->name_en;
    }

    /** The office and all of its descendants (the tree is small, so one query is enough). */
    public static function descendantIdsOf(int $officeId): array
    {
        $byParent = static::query()->get(['id', 'parent_id'])->groupBy('parent_id');
        $ids = [$officeId];
        for ($i = 0; $i < count($ids); $i++) {
            foreach ($byParent->get($ids[$i], []) as $child) {
                $ids[] = $child->id;
            }
        }

        return $ids;
    }
}
