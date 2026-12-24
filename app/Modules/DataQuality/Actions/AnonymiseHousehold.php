<?php

namespace App\Modules\DataQuality\Actions;

use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\DataQuality\Models\DuplicateCandidate;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Messaging\Models\SmsMessage;
use App\Modules\Monitoring\Models\PdmInterview;
use Illuminate\Support\Facades\DB;

/**
 * Erases a household's personal data and keeps only what statistics and accountability need:
 * the reference, location, household composition, and what was delivered (without names).
 *
 * Erased: head of household name, phone, ID number, address, shelter name, exact birth year (kept as decade),
 * proxy names, SMS phone numbers and texts, follow-up comments. Removed: places on lists not yet
 * served, enrolments not yet decided, follow-up calls not yet made, open duplicate checks.
 * Cannot be undone.
 */
class AnonymiseHousehold
{
    public const REASONS = ['consent_withdrawn', 'retention'];

    public function handle(Household $household, string $reason, ?int $userId = null, ?string $channel = null): void
    {
        if ($household->status === 'anonymised') {
            throw new BusinessRuleException('already_anonymised');
        }

        DB::transaction(function () use ($household, $reason, $userId, $channel) {
            $household->forceFill([
                'head_name' => '—',
                'head_birth_year' => intdiv((int) $household->head_birth_year, 10) * 10,
                'phone' => null,
                'national_id' => null,
                'address' => null,
                'shelter_name' => null,
                'coordination_hash' => null,
                'sms_opt_out' => true,
                'status' => 'anonymised',
                'anonymised_at' => now(),
                'anonymised_reason' => $reason,
            ])->save();

            // Members: names erased, birth years rounded to the decade. Sex and flags stay for the statistics.
            DB::table('household_members')->where('household_id', $household->id)
                ->update(['full_name' => '—', 'birth_year' => DB::raw('birth_year - (birth_year % 10)'), 'updated_at' => now()]);

            $unserved = DistributionRecipient::where('household_id', $household->id)->where('status', 'listed')->pluck('id');
            SmsMessage::whereIn('recipient_id', $unserved)->update(['recipient_id' => null]);
            DistributionRecipient::whereIn('id', $unserved)->delete();
            DistributionRecipient::where('household_id', $household->id)->update(['proxy_name' => null]);
            SmsMessage::where('household_id', $household->id)->update(['phone' => '', 'body' => '']); // raw: columns are NOT NULL
            PdmInterview::where('household_id', $household->id)->where('status', 'pending')->delete();
            PdmInterview::where('household_id', $household->id)->whereNotNull('comment')->get()->each(fn ($i) => $i->forceFill(['comment' => null])->save());
            $household->enrolments()->whereIn('status', ['pending_verification', 'verified'])->delete();
            DuplicateCandidate::where('status', 'pending')
                ->where(fn ($q) => $q->where('household_a_id', $household->id)->orWhere('household_b_id', $household->id))->delete();

            Audit::record('household.anonymised', $household, array_filter(['reason' => $reason, 'channel' => $channel]), $userId);
        });
    }
}
