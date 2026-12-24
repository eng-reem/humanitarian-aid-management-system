<?php

namespace App\Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Messaging\Actions\NotifyRecipients;
use App\Modules\Messaging\Gateways\LogSmsGateway;
use App\Modules\Messaging\Models\SmsMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MessageController extends Controller
{
    /** Message log. Phones are masked and redemption codes hidden. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('distributions.manage'), 403);
        $filters = $request->only(['status', 'template', 'distribution']);

        $base = SmsMessage::query()->whereHas('household', fn ($h) => $h->whereIn('office_id', $user->visibleOfficeIds()));
        $messages = (clone $base)->with(['household', 'distribution'])
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['template'] ?? null, fn ($q, $v) => $q->where('template', $v))
            ->when($filters['distribution'] ?? null, fn ($q, $v) => $q->whereHas('distribution', fn ($d) => $d->where('ulid', $v)))
            ->latest('id')->paginate(25)->withQueryString()
            ->through(fn (SmsMessage $m) => [
                'id' => $m->ulid, 'template' => $m->template, 'template_label' => __('sms.template.'.$m->template),
                'status' => $m->status, 'status_label' => __('sms.status.'.$m->status), 'error' => $m->error,
                'phone' => HouseholdResource::mask($m->phone), 'body' => LogSmsGateway::hideCodes($m->body),
                'household' => $m->household ? ['id' => $m->household->ulid, 'reference' => $m->household->reference] : null,
                'distribution' => $m->distribution ? ['id' => $m->distribution->ulid, 'code' => $m->distribution->code] : null,
                'created_at' => $m->created_at?->toIso8601String(), 'sent_at' => $m->sent_at?->toIso8601String(),
            ]);

        return Inertia::render('Messages/Index', [
            'messages' => $messages,
            'filters' => $filters,
            'totals' => (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function bulk(Request $request, Distribution $distribution, NotifyRecipients $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canSeeProjectOffice($distribution->project->office_id), 404);
        abort_unless($user->can('distributions.manage'), 403);
        $template = $request->validate(['template' => ['required', Rule::in(NotifyRecipients::TEMPLATES)]])['template'];
        $result = $action->bulk($distribution, $template, $user);

        return back()->with('success', __('sms.queued', $result));
    }

    public function resend(Request $request, Distribution $distribution, DistributionRecipient $recipient, NotifyRecipients $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canSeeProjectOffice($distribution->project->office_id) && $recipient->distribution_id === $distribution->id
            && $user->canSeeOffice($recipient->household->office_id), 404);
        abort_unless($user->can('distributions.manage') || $user->can('distributions.receipts.record'), 403);
        $action->resendCode($distribution, $recipient, $user);

        return back()->with('success', __('sms.code_resent'));
    }
}
