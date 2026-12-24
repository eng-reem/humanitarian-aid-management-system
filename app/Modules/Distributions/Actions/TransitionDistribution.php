<?php

namespace App\Modules\Distributions\Actions;

use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Distributions\Enums\RecipientStatus;
use App\Modules\Distributions\Models\Distribution;
use Illuminate\Support\Facades\DB;

class TransitionDistribution
{
    public function handle(Distribution $distribution, string $transition, ?string $reason = null): Distribution
    {
        $status = $distribution->status;

        return DB::transaction(function () use ($distribution, $transition, $reason, $status) {
            switch ($transition) {
                case 'start':
                    $this->expect($status, [DistributionStatus::Planned]);
                    if (! $distribution->recipients()->exists()) {
                        throw new BusinessRuleException('no_eligible_households');
                    }
                    $distribution->update(['status' => DistributionStatus::InProgress, 'started_at' => now()]);
                    break;
                case 'close':
                    // Everyone without a receipt is recorded as absent, then the list is locked (DLV-R5).
                    $this->expect($status, [DistributionStatus::InProgress]);
                    $absent = $distribution->recipients()->where('status', RecipientStatus::Listed)->update(['status' => RecipientStatus::Absent]);
                    $distribution->update(['status' => DistributionStatus::Closed, 'closed_at' => now()]);
                    // Parcels or kits not collected go back to the warehouse.
                    $returned = auth()->user() ? app(\App\Modules\Inventory\Actions\StockLedger::class)->returnLeftover($distribution, auth()->user()) : null;
                    Audit::record('distribution.close', $distribution, array_filter(['marked_absent' => $absent, 'stock_returned' => $returned?->quantity]));

                    return $distribution;
                case 'cancel':
                    $this->expect($status, [DistributionStatus::Draft, DistributionStatus::Planned]);
                    if (! $reason) {
                        throw new BusinessRuleException('reason_required');
                    }
                    $distribution->update(['status' => DistributionStatus::Cancelled]);
                    break;
                default:
                    throw new BusinessRuleException('invalid_state_transition');
            }
            Audit::record('distribution.'.$transition, $distribution, array_filter(['reason' => $reason]));

            return $distribution;
        });
    }

    private function expect(DistributionStatus $status, array $allowed): void
    {
        if (! in_array($status, $allowed, true)) {
            throw new BusinessRuleException('invalid_state_transition');
        }
    }
}
