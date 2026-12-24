<?php

namespace App\Modules\Inventory\Models;

use App\Models\User;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Organisation\Models\Office;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Warehouse extends Model
{
    use HasPublicUlid;

    protected $guarded = ['id', 'ulid'];

    protected $casts = ['is_active' => 'boolean'];

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereIn('office_id', $user->visibleOfficeIds());
    }

    /** item_id => balance */
    public function balances(): Collection
    {
        return $this->movements()->selectRaw('item_id, sum(quantity) as balance')->groupBy('item_id')->pluck('balance', 'item_id')->map(fn ($v) => (int) $v);
    }

    public function balanceOf(int $itemId): int
    {
        return (int) $this->movements()->where('item_id', $itemId)->sum('quantity');
    }
}
