<?php

namespace App\Modules\Programmes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organisation\Models\Office;
use App\Modules\Programmes\Actions\ManageGrants;
use App\Modules\Programmes\Enums\ProjectStatus;
use App\Modules\Programmes\Http\Requests\GrantRequest;
use App\Modules\Programmes\Http\Resources\GrantResource;
use App\Modules\Programmes\Models\Donor;
use App\Modules\Programmes\Models\Grant;
use App\Modules\Programmes\Models\GrantReport;
use App\Modules\Programmes\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Grants: list, details with allocations and report deadlines, create and edit (web). */
class GrantController extends Controller
{
    public function __construct(private ManageGrants $grants) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('projects.view'), 403);
        $filters = $request->only(['donor', 'status', 'search']);
        $grants = Grant::visibleTo($request->user())->with(['donor', 'office', 'reports'])->withSum('allocations', 'amount')
            ->when($filters['donor'] ?? null, fn ($q, $v) => $q->whereHas('donor', fn ($d) => $d->where('ulid', $v)))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('title', 'like', "%{$v}%")->orWhere('donor_reference', 'like', "%{$v}%")))
            ->orderByRaw("case status when 'active' then 0 when 'pipeline' then 1 else 2 end")->orderBy('end_date')
            ->paginate(20)->withQueryString();

        return Inertia::render('Grants/Index', [
            'grants' => GrantResource::collection($grants),
            'filters' => $filters,
            'donors' => Donor::orderBy('name')->get()->map(fn ($d) => ['value' => $d->ulid, 'label' => $d->name]),
            'deadlines' => $this->deadlines($request),
            'can' => ['manage' => $request->user()->can('projects.grants.manage'), 'donors' => $request->user()->can('projects.donors.manage')],
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless($request->user()->can('projects.grants.manage'), 403);

        return Inertia::render('Grants/Form', ['grant' => null] + $this->formOptions($request));
    }

    public function store(GrantRequest $request): RedirectResponse
    {
        $grant = $this->grants->saveGrant(null, $request->validated(), $request->user());

        return to_route('grants.show', $grant)->with('success', __('messages.saved'));
    }

    public function show(Request $request, Grant $grant): Response
    {
        $this->authorizeView($request, $grant);
        $grant->load(['donor', 'office', 'reports.submitter']);
        $user = $request->user();
        $canManage = $user->can('projects.grants.manage');

        return Inertia::render('Grants/Show', [
            'grant' => (new GrantResource($grant))->resolve($request),
            'allocations' => $grant->allocations()->with('project')->get()->map(fn ($a) => [
                'project_id' => $a->project->ulid, 'code' => $a->project->code, 'name' => $a->project->name,
                'status' => $a->project->status->value, 'status_label' => __('status.'.$a->project->status->value),
                'amount' => (float) $a->amount, 'shekels' => $grant->toShekels((float) $a->amount),
                'visible' => $a->project->office_id && $user->canSeeProjectOffice($a->project->office_id),
            ]),
            'reports' => $grant->reports->map(fn (GrantReport $r) => [
                'id' => $r->ulid, 'type' => $r->type, 'type_label' => __('grant.report_type.'.$r->type), 'title' => $r->title,
                'due_date' => $r->due_date->toDateString(), 'state' => $r->state(),
                'submitted_at' => $r->submitted_at?->toIso8601String(), 'submitted_by' => $r->submitter?->name,
            ]),
            // Projects this user may fund from the grant (visible, not closed or cancelled). Choosing one already funded changes its amount.
            'projects' => $canManage && $grant->status !== 'closed'
                ? Project::visibleTo($user)->whereNotIn('status', [ProjectStatus::Closed, ProjectStatus::Cancelled])->orderBy('code')
                    ->get(['ulid', 'code', 'name'])->map(fn ($p) => ['value' => $p->ulid, 'label' => "{$p->code} — {$p->name}"])
                : [],
            'reportTypes' => collect(config('aid.grant_report_types'))->map(fn ($t) => ['value' => $t, 'label' => __('grant.report_type.'.$t)]),
            'can' => ['manage' => $canManage],
        ]);
    }

    public function edit(Request $request, Grant $grant): Response
    {
        abort_unless($request->user()->can('projects.grants.manage'), 403);
        $this->authorizeView($request, $grant);

        return Inertia::render('Grants/Form', ['grant' => (new GrantResource($grant->load('donor')))->resolve($request) + ['office_id' => $grant->office_id, 'donor_id' => $grant->donor->ulid]] + $this->formOptions($request));
    }

    public function update(GrantRequest $request, Grant $grant): RedirectResponse
    {
        $this->authorizeView($request, $grant);
        $this->grants->saveGrant($grant, $request->validated(), $request->user());

        return to_route('grants.show', $grant)->with('success', __('messages.saved'));
    }

    public function allocate(Request $request, Grant $grant): RedirectResponse
    {
        abort_unless($request->user()->can('projects.grants.manage'), 403);
        $this->authorizeView($request, $grant);
        $data = $request->validate(['project_id' => 'required|string', 'amount' => 'required|numeric|min:0.01|max:999999999999']);
        $project = Project::visibleTo($request->user())->where('ulid', $data['project_id'])->firstOrFail();
        $this->grants->allocate($grant, $project, (float) $data['amount'], $request->user());

        return back()->with('success', __('messages.saved'));
    }

    public function removeAllocation(Request $request, Grant $grant, Project $project): RedirectResponse
    {
        abort_unless($request->user()->can('projects.grants.manage'), 403);
        $this->authorizeView($request, $grant);
        abort_unless(Project::visibleTo($request->user())->whereKey($project->id)->exists(), 404);
        $this->grants->removeAllocation($grant, $project, $request->user());

        return back()->with('success', __('messages.saved'));
    }

    public function storeReport(Request $request, Grant $grant): RedirectResponse
    {
        abort_unless($request->user()->can('projects.grants.manage'), 403);
        $this->authorizeView($request, $grant);
        $data = $request->validate([
            'type' => ['required', Rule::in(config('aid.grant_report_types'))],
            'title' => 'required|string|max:150',
            'due_date' => 'required|date|after_or_equal:'.$grant->start_date->toDateString(),
        ]);
        $this->grants->addReport($grant, $data, $request->user());

        return back()->with('success', __('messages.saved'));
    }

    public function submitReport(Request $request, GrantReport $report): RedirectResponse
    {
        abort_unless($request->user()->can('projects.grants.manage'), 403);
        $this->authorizeView($request, $report->grant);
        $this->grants->submitReport($report, $request->user());

        return back()->with('success', __('messages.saved'));
    }

    public function destroyReport(Request $request, GrantReport $report): RedirectResponse
    {
        abort_unless($request->user()->can('projects.grants.manage'), 403);
        $this->authorizeView($request, $report->grant);
        $this->grants->removeReport($report, $request->user());

        return back()->with('success', __('messages.saved'));
    }

    /** Reports not yet submitted, due within 30 days or late, for the grants this user can see. */
    private function deadlines(Request $request): array
    {
        return GrantReport::whereNull('submitted_at')->where('due_date', '<=', today()->addDays(30))
            ->whereHas('grant', fn ($g) => $g->visibleTo($request->user())->where('status', '!=', 'closed'))
            ->with('grant.donor')->orderBy('due_date')->limit(8)->get()
            ->map(fn ($r) => ['grant_id' => $r->grant->ulid, 'donor' => $r->grant->donor->name, 'reference' => $r->grant->donor_reference,
                'title' => $r->title, 'due_date' => $r->due_date->toDateString(), 'state' => $r->state()])->all();
    }

    private function authorizeView(Request $request, Grant $grant): void
    {
        abort_unless($request->user()->can('projects.view'), 403);
        abort_unless(Grant::visibleTo($request->user())->whereKey($grant->id)->exists(), 404);
    }

    private function formOptions(Request $request): array
    {
        return [
            'donors' => Donor::where('is_active', true)->orderBy('name')->get()->map(fn ($d) => ['value' => $d->ulid, 'label' => $d->name]),
            'offices' => Office::whereIn('id', $request->user()->visibleOfficeIds())->where('type', '!=', 'field')->get()->map(fn ($o) => ['value' => $o->id, 'label' => $o->name]),
            'currencies' => collect(config('aid.grant_currencies'))->map(fn ($c) => ['value' => $c, 'label' => $c]),
            'statuses' => collect(['pipeline', 'active', 'closed'])->map(fn ($s) => ['value' => $s, 'label' => __('grant.status.'.$s)]),
            'baseCurrency' => config('aid.currency'),
        ];
    }
}
