<?php

namespace App\Modules\Messaging\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Distributions\Enums\Modality;
use App\Modules\Distributions\Enums\RecipientStatus;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Messaging\Jobs\SendSmsBatch;
use App\Modules\Messaging\Models\SmsMessage;
use Illuminate\Support\Facades\DB;

/**
 * Builds and queues SMS for the households on a distribution list (always in Arabic).
 * - "notice": date, place and entitlement (all modalities).
 * - "code": the cash redemption code. Codes go only to the phone on file.
 * Households without a phone or who opted out are skipped; nobody gets the same
 * message twice for one distribution.
 */
class NotifyRecipients
{
    public const TEMPLATES = ['notice', 'code'];

    public function bulk(Distribution $distribution, string $template, User $user): array
    {
        $this->check($distribution, $template);
        $already = SmsMessage::where('distribution_id', $distribution->id)->where('template', $template)->pluck('recipient_id')->flip();

        $recipients = $distribution->recipients()->with('household')->where('status', RecipientStatus::Listed)
            ->whereHas('household', fn ($h) => $h->whereIn('office_id', $user->visibleOfficeIds()))->get();
        $skipped = 0;
        $ids = [];
        DB::transaction(function () use ($recipients, $already, $distribution, $template, $user, &$skipped, &$ids) {
            foreach ($recipients as $recipient) {
                if (isset($already[$recipient->id]) || ! $recipient->household->phone || $recipient->household->sms_opt_out) {
                    $skipped++;

                    continue;
                }
                $ids[] = $this->queue($distribution, $recipient, $template, $user)->id;
            }
        });
        foreach (array_chunk($ids, 200) as $chunk) {
            SendSmsBatch::dispatch($chunk);
        }
        Audit::record('sms.bulk_queued', $distribution, ['template' => $template, 'queued' => count($ids), 'skipped' => $skipped]);

        return ['queued' => count($ids), 'skipped' => $skipped];
    }

    /** Resend the code to one household (lost voucher), limited per distribution. */
    public function resendCode(Distribution $distribution, DistributionRecipient $recipient, User $user): SmsMessage
    {
        $this->check($distribution, 'code');
        if ($recipient->status !== RecipientStatus::Listed) {
            throw new BusinessRuleException('receipt_already_recorded');
        }
        if (! $recipient->household->phone || $recipient->household->sms_opt_out) {
            throw new BusinessRuleException('sms_no_phone');
        }
        if (SmsMessage::where('recipient_id', $recipient->id)->where('template', 'code')->count() >= config('aid.sms.max_code_resends')) {
            throw new BusinessRuleException('sms_limit');
        }
        $message = $this->queue($distribution, $recipient, 'code', $user);
        SendSmsBatch::dispatch([$message->id]);
        Audit::record('sms.code_resent', $distribution, ['recipient' => $recipient->id]);

        return $message;
    }

    private function check(Distribution $distribution, string $template): void
    {
        if (! in_array($distribution->status, [DistributionStatus::Planned, DistributionStatus::InProgress], true)) {
            throw new BusinessRuleException('distribution_not_open_for_sms');
        }
        if ($template === 'code' && $distribution->modality !== Modality::Cash) {
            throw new BusinessRuleException('sms_code_cash_only');
        }
    }

    private function queue(Distribution $distribution, DistributionRecipient $recipient, string $template, User $user): SmsMessage
    {
        return SmsMessage::create([
            'household_id' => $recipient->household_id,
            'distribution_id' => $distribution->id,
            'recipient_id' => $recipient->id,
            'template' => $template,
            'phone' => $recipient->household->phone,
            'body' => self::body($distribution, $recipient, $template),
            'status' => 'queued',
            'created_by' => $user->id,
        ]);
    }

    public static function body(Distribution $distribution, DistributionRecipient $recipient, string $template): string
    {
        $params = [
            'org' => __('sms.org', [], 'ar'),
            'date' => $distribution->planned_date->format('d/m'),
            'location' => $distribution->location,
            'item' => __('modality.'.$distribution->modality->value, [], 'ar'),
            'quantity' => $recipient->quantity,
            'amount' => rtrim(rtrim((string) $recipient->amount, '0'), '.'),
            'code' => DistributionRecipient::formatCode($recipient->redemption_code),
            'expires' => $distribution->codes_expire_at?->format('d/m'),
        ];
        $key = $template === 'code' ? 'sms.code' : ($distribution->modality === Modality::Cash ? 'sms.notice_cash' : 'sms.notice');

        return __($key, $params, 'ar');
    }
}
