<?php

namespace App\Modules\Distributions\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Distributions\Actions\GenerateRecipientList;
use App\Modules\Distributions\Actions\RecordReceipt;
use App\Modules\Distributions\Actions\SaveDistribution;
use App\Modules\Distributions\Actions\TransitionDistribution;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Distributions\Enums\Modality;
use App\Modules\Distributions\Http\Requests\DistributionRequest;
use App\Modules\Distributions\Http\Resources\DistributionResource;
use App\Modules\Distributions\Http\Resources\RecipientResource;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Programmes\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DistributionController extends Controller
{
    use DistributionAccess;

    public function index(Request $request): Response
    {
        $this->need($request->user(), 'distributions.view', 'distributions:read');
        $filters = $request->only(['status', 'modality', 'search']);
        $query = $this->withStats(Distribution::visibleTo($request->user())->with('project'))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['modality'] ?? null, fn ($q, $v) => $q->where('modality', $v))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('title', 'like', "%{$v}%")->orWhere('code', 'like', "%{$v}%")))
            ->latest('planned_date');

        return Inertia::render('Distributions/Index', [
            'distributions' => DistributionResource::collection($query->paginate(15)->withQueryString()),
            'filters' => $filters,
            'options' => $this->options(),
        ]);
    }

    public function create(Request $request, Project $project): Response
    {
        abort_unless($request->user()->canSeeProjectOffice($project->office_id), 404);
        $this->need($request->user(), 'distributions.manage', 'distributions:write');

        return Inertia::render('Distributions/Form', [
            'project' => ['id' => $project->ulid, 'code' => $project->code, 'name' => $project->name,
                'start_date' => $project->start_date->toDateString(), 'end_date' => $project->end_date->toDateString(), 'currency' => $project->currency],
            'distribution' => null,
            'options' => $this->options(),
        ]);
    }

    public function store(DistributionRequest $request, Project $project, SaveDistribution $action): RedirectResponse
    {
        abort_unless($request->user()->canSeeProjectOffice($project->office_id), 404);
        $this->need($request->user(), 'distributions.manage', 'distributions:write');
        $distribution = $action->create($project->load('office'), $request->validated(), $request->user()->id);

        return to_route('distributions.show', $distribution)->with('success', __('messages.saved'));
    }

    public function show(Request $request, Distribution $distribution): Response
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.view', 'distributions:read');
        $distribution = $this->withStats(Distribution::whereKey($distribution->id)->with('project'))->first();
        $search = $request->input('search');

        $recipients = $distribution->recipients()->with(['household', 'receiver'])
            ->whereHas('household', fn ($h) => $h->whereIn('office_id', $request->user()->visibleOfficeIds()))
            ->when($request->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($search, fn ($q) => $q->whereHas('household', fn ($h) => $h->where('reference', 'like', "%{$search}%")))
            ->orderBy('id')->paginate(25)->withQueryString();

        $user = $request->user();

        return Inertia::render('Distributions/Show', [
            'distribution' => new DistributionResource($distribution),
            'recipients' => RecipientResource::collection($recipients),
            'filters' => $request->only(['status', 'search']),
            'governorates' => collect(\App\Modules\Beneficiaries\Models\Household::accessibleGovernorates())
                ->map(fn ($g) => ['value' => $g, 'label' => __('governorate.'.$g)])->values(),
            'can' => [
                'manage' => $user->can('distributions.manage'),
                'lifecycle' => $user->can('distributions.lifecycle'),
                'record' => $user->can('distributions.receipts.record') && $distribution->status === DistributionStatus::InProgress,
                'offline' => $user->can('distributions.receipts.record') && in_array($distribution->status, [DistributionStatus::Planned, DistributionStatus::InProgress], true),
                'vouchers' => $user->can('distributions.manage') && in_array($distribution->status, [DistributionStatus::Planned, DistributionStatus::InProgress], true),
                'sms' => $user->can('distributions.manage') && in_array($distribution->status, [DistributionStatus::Planned, DistributionStatus::InProgress], true),
                'resend' => ($user->can('distributions.manage') || $user->can('distributions.receipts.record'))
                    && $distribution->modality->value === 'cash' && in_array($distribution->status, [DistributionStatus::Planned, DistributionStatus::InProgress], true),
            ],
            'coordination' => \App\Modules\Coordination\Support\CoordinationHash::enabled(),
            'movedAway' => in_array($distribution->status, [DistributionStatus::Planned, DistributionStatus::InProgress], true) ? $distribution->movedAwayCount() : 0,
            'stock' => $this->stockPanel($distribution, $user),
            'pdm' => [
                'survey' => \App\Modules\Monitoring\Models\PdmSurvey::where('distribution_id', $distribution->id)->value('ulid'),
                'can_create' => $user->can('monitoring.manage') && in_array($distribution->status, [DistributionStatus::InProgress, DistributionStatus::Closed], true),
            ],
            'sms' => \App\Modules\Messaging\Models\SmsMessage::where('distribution_id', $distribution->id)
                ->selectRaw('template, status, count(*) as total')->groupBy('template', 'status')->get()
                ->groupBy('template')->map(fn ($rows) => $rows->pluck('total', 'status')),
        ]);
    }

    /** In-kind only: units needed, sent from the warehouse and handed over, plus warehouses that can supply. */
    private function stockPanel(Distribution $distribution, \App\Models\User $user): ?array
    {
        if ($distribution->modality->value === 'cash' || ! $user->can('inventory.view')) {
            return null;
        }
        $ledger = \App\Modules\Inventory\Actions\StockLedger::class;
        $item = \App\Modules\Inventory\Models\InventoryItem::forModality($distribution->modality->value);
        $required = $ledger::required($distribution);
        $dispatched = $ledger::dispatched($distribution);
        $warehouses = \App\Modules\Inventory\Models\Warehouse::visibleTo($user)->where('is_active', true)
            ->when($distribution->warehouse_id, fn ($q) => $q->whereKey($distribution->warehouse_id))->orderBy('code')->get();

        return [
            'item' => $item?->name,
            'required' => $required,
            'dispatched' => $dispatched,
            'delivered' => $ledger::delivered($distribution),
            'missing' => max(0, $required - $dispatched),
            'warehouse' => $distribution->warehouse ? ['id' => $distribution->warehouse->ulid, 'code' => $distribution->warehouse->code, 'name' => $distribution->warehouse->name] : null,
            'options' => $item ? $warehouses->map(fn ($w) => ['value' => $w->ulid, 'label' => "{$w->code} · {$w->name}", 'balance' => $w->balanceOf($item->id)])->values() : [],
            'can_dispatch' => $user->can('inventory.manage') && in_array($distribution->status, [DistributionStatus::Planned, DistributionStatus::InProgress], true),
        ];
    }

    public function generate(Request $request, Distribution $distribution, GenerateRecipientList $action): RedirectResponse
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.manage', 'distributions:write');
        $count = $action->handle($distribution, (int) $request->input('min_score', 0), $this->targetGovernorate($request), $request->boolean('skip_partner_assisted'));
        $skipped = $action->skipped;

        return back()->with('success', __('messages.list_generated', ['count' => $count]).($skipped ? ' '.__('coord.skipped', ['count' => $skipped]) : ''));
    }

    public function transition(Request $request, Distribution $distribution, string $transition, TransitionDistribution $action): RedirectResponse
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.lifecycle', 'distributions:write');
        $action->handle($distribution, $transition, $request->input('reason'));

        return back()->with('success', __('messages.status_changed'));
    }

    public function receipt(Request $request, Distribution $distribution, DistributionRecipient $recipient, RecordReceipt $action): RedirectResponse
    {
        $this->inScope($request->user(), $distribution);
        abort_unless($recipient->distribution_id === $distribution->id, 404);
        $this->need($request->user(), 'distributions.receipts.record', 'distributions:write');
        $data = $request->validate(['proxy_name' => 'nullable|string|max:100']);
        $action->forRecipient($recipient->setRelation('distribution', $distribution), $request->user()->id, 'web', $data['proxy_name'] ?? null);

        return back()->with('success', __('messages.receipt_recorded'));
    }

    /** Redemption point: enter the code printed on the household's voucher. */
    public function redeemForm(Request $request, Distribution $distribution): Response
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.receipts.record', 'distributions:write');
        $distribution = $this->withStats(Distribution::whereKey($distribution->id)->with('project'))->first();

        return Inertia::render('Distributions/Redeem', [
            'distribution' => new DistributionResource($distribution),
            'result' => session('redeemed'),
        ]);
    }

    public function redeem(Request $request, Distribution $distribution, RecordReceipt $action): RedirectResponse
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.receipts.record', 'distributions:write');
        $data = $request->validate(['code' => 'required|string|max:20', 'proxy_name' => 'nullable|string|max:100']);
        $recipient = $action->byCode($distribution, $data['code'], $request->user()->id, 'code', $data['proxy_name'] ?? null)->load('household');

        return back()->with('redeemed', (new RecipientResource($recipient))->resolve($request))->with('success', __('messages.receipt_recorded'));
    }

    /** Printable vouchers with redemption codes. Viewing the codes is audited. */
    public function vouchers(Request $request, Distribution $distribution): Response
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.manage', 'distributions:write');
        \App\Modules\Core\Support\Audit::record('distribution.vouchers_viewed', $distribution);
        $distribution->load('project');

        return Inertia::render('Distributions/Vouchers', [
            'distribution' => new DistributionResource($distribution),
            'vouchers' => $distribution->recipients()->with('household')->where('status', 'listed')->orderBy('id')->get()->map(fn ($r) => [
                'reference' => $r->household->reference,
                'head_name' => $request->user()->can('beneficiaries.pii.view') ? $r->household->head_name : \App\Modules\Beneficiaries\Http\Resources\HouseholdResource::initials($r->household->head_name),
                'code' => DistributionRecipient::formatCode($r->redemption_code),
                'quantity' => $r->quantity,
                'amount' => $r->amount !== null ? (string) $r->amount : null,
            ]),
        ]);
    }

    private function options(): array
    {
        return [
            'statuses' => collect(DistributionStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => __('dstatus.'.$s->value)]),
            'modalities' => collect(Modality::cases())->map(fn ($s) => ['value' => $s->value, 'label' => __('modality.'.$s->value)]),
            'areas' => collect(\App\Modules\Beneficiaries\Models\Household::accessibleGovernorates())->map(fn ($g) => [
                'value' => $g, 'label' => __('governorate.'.$g),
                'localities' => collect(config("aid.governorates.{$g}"))->map(fn ($l) => ['value' => $l, 'label' => __('locality.'.$l)])->values(),
            ])->values(),
        ];
    }

    private function targetGovernorate(Request $request): ?string
    {
        $request->validate(['governorate' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(config('aid.governorates')))]]);

        return $request->input('governorate') ?: null;
    }
}
