<?php

namespace App\Modules\Inventory\Models;

use App\Models\User;
use App\Modules\Core\Concerns\HasPublicUlid;
use App\Modules\Distributions\Models\Distribution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of the stock ledger. Append-only. */
class StockMovement extends Model
{
    use HasPublicUlid;

    public const TYPES = ['receipt', 'dispatch', 'return', 'loss', 'adjustment'];

    protected $guarded = ['id', 'ulid'];

    protected $casts = ['occurred_at' => 'datetime', 'quantity' => 'integer'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Stock movements cannot be changed; record a correcting movement.'));
        static::deleting(fn () => throw new \LogicException('Stock movements cannot be deleted.'));
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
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
