<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Distributions\Enums\Modality;
use App\Modules\Distributions\Enums\RecipientStatus;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Support\Facades\DB;

/**
 * All stock changes go through here. Each one locks the warehouse row, so two
 * people can never dispatch the same last parcels, and no balance goes below zero.
 */
class StockLedger
{
    /** Goods received from a supplier or donor (goods received note). */
    public function receive(Warehouse $warehouse, InventoryItem $item, int $quantity, User $user, array $meta = []): StockMovement
    {
        if ($quantity <= 0) {
            throw new BusinessRuleException('stock_quantity_invalid');
        }

        return $this->record($warehouse, $item, 'receipt', $quantity, $user, $meta);
    }

    /** Damaged, expired or stolen goods (positive quantity is taken out), or a count correction (signed). */
    public function writeOff(Warehouse $warehouse, InventoryItem $item, string $type, int $quantity, string $note, User $user): StockMovement
    {
        if (! in_array($type, ['loss', 'adjustment'], true) || $quantity === 0 || ($type === 'loss' && $quantity < 0)) {
            throw new BusinessRuleException('stock_quantity_invalid');
        }
        if (trim($note) === '') {
            throw new BusinessRuleException('reason_required');
        }

        return $this->record($warehouse, $item, $type, $type === 'loss' ? -$quantity : $quantity, $user, ['note' => $note]);
    }

    /**
     * Sends parcels or kits to a distribution. Without a quantity, sends what the list
     * still needs. A distribution draws from one warehouse only.
     */
    public function dispatch(Distribution $distribution, Warehouse $warehouse, User $user, ?int $quantity = null, ?string $reference = null): StockMovement
    {
        if ($distribution->modality === Modality::Cash) {
            throw new BusinessRuleException('stock_cash_distribution');
        }
        if (! in_array($distribution->status, [DistributionStatus::Planned, DistributionStatus::InProgress], true)) {
            throw new BusinessRuleException('distribution_not_open_for_stock');
        }
        if ($distribution->warehouse_id && $distribution->warehouse_id !== $warehouse->id) {
            throw new BusinessRuleException('stock_other_warehouse');
        }
        $quantity ??= self::required($distribution) - self::dispatched($distribution);
        if ($quantity <= 0) {
            throw new BusinessRuleException('stock_nothing_to_dispatch');
        }
        $item = InventoryItem::forModality($distribution->modality->value);

        return DB::transaction(function () use ($distribution, $warehouse, $item, $quantity, $user, $reference) {
            $distribution->update(['warehouse_id' => $warehouse->id]);

            return $this->record($warehouse, $item, 'dispatch', -$quantity, $user, ['distribution_id' => $distribution->id, 'reference' => $reference]);
        });
    }

    /** At closing: what was sent out but not handed over goes back on the shelf. */
    public function returnLeftover(Distribution $distribution, User $user): ?StockMovement
    {
        if (! $distribution->warehouse_id) {
            return null;
        }
        $left = self::dispatched($distribution) - self::delivered($distribution);
        if ($left <= 0) {
            return null;
        }

        return $this->record($distribution->warehouse, InventoryItem::forModality($distribution->modality->value), 'return', $left, $user,
            ['distribution_id' => $distribution->id]);
    }

    /** Units the list needs: listed + already received. */
    public static function required(Distribution $distribution): int
    {
        return (int) $distribution->recipients()->whereIn('status', [RecipientStatus::Listed, RecipientStatus::Received])->sum('quantity');
    }

    /** Net units sent to the distribution (dispatches minus returns). */
    public static function dispatched(Distribution $distribution): int
    {
        return (int) -StockMovement::where('distribution_id', $distribution->id)->sum('quantity');
    }

    public static function delivered(Distribution $distribution): int
    {
        return (int) $distribution->recipients()->where('status', RecipientStatus::Received)->sum('quantity');
    }

    private function record(Warehouse $warehouse, InventoryItem $item, string $type, int $signed, User $user, array $meta): StockMovement
    {
        return DB::transaction(function () use ($warehouse, $item, $type, $signed, $user, $meta) {
            $locked = Warehouse::whereKey($warehouse->id)->lockForUpdate()->first();
            if (! $locked->is_active) {
                throw new BusinessRuleException('warehouse_inactive');
            }
            if ($signed < 0 && $locked->balanceOf($item->id) + $signed < 0) {
                throw new BusinessRuleException('stock_insufficient');
            }
            $movement = StockMovement::create([
                'warehouse_id' => $warehouse->id,
                'item_id' => $item->id,
                'type' => $type,
                'quantity' => $signed,
                'distribution_id' => $meta['distribution_id'] ?? null,
                'reference' => $meta['reference'] ?? null,
                'source' => $meta['source'] ?? null,
                'note' => $meta['note'] ?? null,
                'occurred_at' => $meta['occurred_at'] ?? now(),
                'created_by' => $user->id,
            ]);
            Audit::record('stock.'.$type, $movement, ['warehouse' => $warehouse->code, 'item' => $item->code, 'quantity' => $signed]);

            return $movement;
        });
    }
}
