<?php

namespace App\Modules\Distributions\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Distributions\Actions\RecordReceipt;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Distributions\Enums\RecipientStatus;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Distribution day without a connection. The officer opens this page while online; the list
 * (only what is needed at the point) is kept on the device, receipts are recorded locally and
 * sent when the connection is back. The server re-checks every receipt.
 *
 * On the device: reference, first name and initials, household size, entitlement, and for cash
 * a salted hash of each code (never the code). The device copy is meant for one day.
 */
class OfflineController extends Controller
{
    public const MAX_SYNC = 500;

    public function pack(Request $request, Distribution $distribution): Response
    {
        $user = $request->user();
        abort_unless($user->can('distributions.receipts.record') && $user->canSeeProjectOffice($distribution->project->office_id), 404);
        abort_unless(in_array($distribution->status, [DistributionStatus::Planned, DistributionStatus::InProgress], true), 404);

        $salt = bin2hex(random_bytes(16));
        $cash = $distribution->modality->value === 'cash';
        $recipients = $distribution->recipients()->with('household')->whereIn('status', [RecipientStatus::Listed, RecipientStatus::Received])
            ->whereHas('household', fn ($h) => $h->whereIn('office_id', $user->visibleOfficeIds()))
            ->orderBy('id')->get();
        Audit::record('distribution.offline_pack', $distribution, ['recipients' => $recipients->count()]);

        return Inertia::render('Distributions/Offline', [
            'pack' => [
                'id' => $distribution->ulid,
                'code' => $distribution->code,
                'title' => $distribution->title,
                'location' => $distribution->location,
                'date' => $distribution->planned_date->toDateString(),
                'status' => $distribution->status->value,
                'cash' => $cash,
                'entitlement' => $cash ? (float) $distribution->cash_amount : (int) $distribution->items_per_household,
                'expires' => $distribution->codes_expire_at?->toDateString(),
                'salt' => $salt,
                'generated_at' => now()->toIso8601String(),
                'recipients' => $recipients->map(fn (DistributionRecipient $r) => [
                    'id' => $r->ulid,
                    'ref' => $r->household->reference,
                    'name' => self::shortName($r->household->head_name),
                    'size' => $r->household->size,
                    'received' => $r->status === RecipientStatus::Received,
                    'code_hash' => $cash ? hash('sha256', $salt.\App\Modules\Core\Support\BlindIndex::normaliseCode($r->redemption_code)) : null,
                ])->values(),
            ],
        ]);
    }

    /** Each item: {ref: device id, recipient: ulid, at: ISO time, proxy?: name}. One result per item. */
    public function sync(Request $request, Distribution $distribution, RecordReceipt $record): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('distributions.receipts.record') && $user->canSeeProjectOffice($distribution->project->office_id), 404);
        $data = $request->validate([
            'items' => ['required', 'array', 'max:'.self::MAX_SYNC],
            'items.*.ref' => ['required', 'string', 'max:40'],
            'items.*.recipient' => ['required', 'string', 'max:30'],
            'items.*.at' => ['required', 'date'],
            'items.*.proxy' => ['nullable', 'string', 'max:100'],
        ]);

        $results = [];
        foreach ($data['items'] as $item) {
            $recipient = $distribution->recipients()->where('ulid', $item['recipient'])
                ->whereHas('household', fn ($h) => $h->whereIn('office_id', $user->visibleOfficeIds()))->first();
            if (! $recipient) {
                $results[] = ['ref' => $item['ref'], 'result' => 'not_found'];

                continue;
            }
            if ($recipient->offline_ref === $item['ref']) {
                $results[] = ['ref' => $item['ref'], 'result' => 'ok']; // already synced before

                continue;
            }
            // Device clocks drift: never in the future, never before the list existed.
            $at = Carbon::parse($item['at'])->min(now())->max($recipient->created_at);
            try {
                $record->forRecipient($recipient->setRelation('distribution', $distribution), $user->id, 'offline', $item['proxy'] ?? null, $at, $item['ref']);
                $results[] = ['ref' => $item['ref'], 'result' => 'ok'];
            } catch (BusinessRuleException $e) {
                $results[] = ['ref' => $item['ref'], 'result' => $e->errorCode, 'message' => $e->getMessage()];
            }
        }
        $ok = collect($results)->where('result', 'ok')->count();
        Audit::record('distribution.offline_synced', $distribution, ['items' => count($results), 'ok' => $ok]);

        return response()->json(['results' => $results, 'ok' => $ok]);
    }

    /** "Suad Hamdan Abu Ali" → "Suad H. A." — enough to recognise, little to lose. */
    public static function shortName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $first = array_shift($parts) ?? '';

        return trim($first.' '.implode(' ', array_map(fn ($p) => mb_substr($p, 0, 1).'.', $parts)));
    }
}
