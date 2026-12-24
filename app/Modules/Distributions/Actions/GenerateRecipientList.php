<?php

namespace App\Modules\Distributions\Actions;

use App\Modules\Beneficiaries\Enums\EnrolmentStatus;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Core\Support\BlindIndex;
use App\Modules\Core\Support\DataEncrypter;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Distributions\Enums\RecipientStatus;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds the recipient list from the project's ELIGIBLE households (DLV-R1)
 * and gives every household a unique redemption code for its voucher.
 */
class GenerateRecipientList
{
    /** Households left out by the last run because a partner already assisted them. */
    public int $skipped = 0;

    public function __construct(private BlindIndex $index, private DataEncrypter $encrypter) {}

    /** @param string|null $governorate  overrides the distribution's own target area (API, one-off lists) */
    public function handle(Distribution $distribution, int $minScore = 0, ?string $governorate = null, bool $skipPartnerAssisted = false): int
    {
        if (! in_array($distribution->status, [DistributionStatus::Draft, DistributionStatus::Planned], true)) {
            throw new BusinessRuleException('distribution_locked');
        }
        if ($distribution->recipients()->where('status', '!=', RecipientStatus::Listed)->exists()) {
            throw new BusinessRuleException('distribution_locked');
        }

        $localities = null;
        if (! $governorate) {
            $governorate = $distribution->target_governorate;
            $localities = $distribution->target_localities;
        }

        $households = $distribution->project->enrolments()
            ->where('status', EnrolmentStatus::Eligible)
            ->whereHas('household', fn ($q) => $q->where('status', 'active')->where('vulnerability_score', '>=', $minScore)
                ->when($governorate, fn ($h) => $h->where('current_governorate', $governorate))
                ->when($localities, fn ($h) => $h->whereIn('current_locality', $localities)))
            ->pluck('household_id');

        $skipped = $this->skipped = 0;
        if ($skipPartnerAssisted) {
            // Same type of assistance from a partner within the coordination window around the planned date.
            $window = (int) config('aid.coordination_window_days');
            $covered = \App\Modules\Coordination\Models\PartnerAssistance::whereIn('household_id', $households)
                ->where('assistance_type', \App\Modules\Coordination\Support\CoordinationHash::typeOf($distribution->modality->value))
                ->whereBetween('assisted_on', [$distribution->planned_date->copy()->subDays($window), $distribution->planned_date->copy()->addDays($window)])
                ->distinct()->pluck('household_id');
            $skipped = $this->skipped = $covered->count();
            $households = $households->diff($covered)->values();
        }

        if ($households->isEmpty()) {
            throw new BusinessRuleException('no_eligible_households');
        }

        return DB::transaction(function () use ($distribution, $households, $minScore, $governorate, $localities, $skipped) {
            $distribution->recipients()->delete();
            $now = now();
            $rows = [];
            $used = [];
            foreach ($households as $householdId) {
                do {
                    $code = $this->newCode();
                    $hash = $this->index->hash('dlv.code', $code);
                } while (isset($used[$hash]) || DistributionRecipient::where('redemption_code_index', $hash)->exists());
                $used[$hash] = true;

                $rows[] = [
                    'ulid' => (string) Str::ulid(),
                    'distribution_id' => $distribution->id,
                    'household_id' => $householdId,
                    'status' => RecipientStatus::Listed->value,
                    'quantity' => $distribution->items_per_household,
                    'amount' => $distribution->cash_amount,
                    'redemption_code' => $this->encrypter->encrypt($code),
                    'redemption_code_index' => $hash,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DistributionRecipient::insert($chunk);
            }
            $distribution->update(['status' => DistributionStatus::Planned]);
            Audit::record('distribution.list_generated', $distribution, ['recipients' => count($rows), 'min_score' => $minScore, 'governorate' => $governorate, 'localities' => $localities, 'skipped_partner_assisted' => $skipped]);

            return count($rows);
        });
    }

    private function newCode(): string
    {
        $alphabet = config('aid.code_alphabet');
        $code = '';
        for ($i = 0; $i < config('aid.code_length'); $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }
}
