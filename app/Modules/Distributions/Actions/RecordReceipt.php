<?php

namespace App\Modules\Distributions\Actions;

use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Core\Support\BlindIndex;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Distributions\Enums\RecipientStatus;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;

/**
 * Records that a household received its parcel, kit or cash.
 * Two ways: staff mark a recipient on the list, or the household's
 * redemption code is entered at the distribution / cash point.
 */
class RecordReceipt
{
    public function __construct(private BlindIndex $index) {}

    /** @param \DateTimeInterface|null $receivedAt  when it happened (offline receipts are synced later) */
    public function forRecipient(DistributionRecipient $recipient, int $userId, string $channel, ?string $proxyName = null, ?\DateTimeInterface $receivedAt = null, ?string $offlineRef = null): DistributionRecipient
    {
        $distribution = $recipient->distribution;
        if ($distribution->status !== DistributionStatus::InProgress) {
            throw new BusinessRuleException('distribution_not_in_progress');
        }

        // In-kind goods drawn from a warehouse: cannot hand over more than was sent out.
        if ($distribution->warehouse_id
            && \App\Modules\Inventory\Actions\StockLedger::delivered($distribution) + $recipient->quantity > \App\Modules\Inventory\Actions\StockLedger::dispatched($distribution)) {
            throw new BusinessRuleException('stock_exhausted');
        }

        // Atomic update: only succeeds if still "listed", so two parallel requests
        // can never record two receipts for the same household (DLV-R2).
        $updated = DistributionRecipient::whereKey($recipient->id)
            ->where('status', RecipientStatus::Listed)
            ->update([
                'status' => RecipientStatus::Received,
                'received_at' => $receivedAt ?? now(),
                'received_by' => $userId,
                'receipt_channel' => $channel,
                'proxy_name' => $proxyName,
                'offline_ref' => $offlineRef,
            ]);
        if (! $updated) {
            throw new BusinessRuleException('receipt_already_recorded');
        }
        $recipient->refresh();
        Audit::record('distribution.receipt_recorded', $recipient, ['channel' => $channel, 'proxy' => (bool) $proxyName]);

        return $recipient;
    }

    public function byCode(Distribution $distribution, string $code, int $userId, string $channel, ?string $proxyName = null): DistributionRecipient
    {
        $hash = $this->index->hash('dlv.code', BlindIndex::normaliseCode($code));
        $recipient = DistributionRecipient::where('redemption_code_index', $hash)->first();

        if (! $recipient || $recipient->distribution_id !== $distribution->id) {
            Audit::record('distribution.code_rejected', $distribution);
            throw new BusinessRuleException('invalid_code');
        }
        if ($distribution->codes_expire_at && now()->startOfDay()->gt($distribution->codes_expire_at)) {
            throw new BusinessRuleException('code_expired');
        }
        if ($recipient->status === RecipientStatus::Received) {
            throw new BusinessRuleException('receipt_already_recorded');
        }
        $recipient->setRelation('distribution', $distribution);

        return $this->forRecipient($recipient, $userId, $channel === 'api' ? 'api' : 'code', $proxyName);
    }
}
