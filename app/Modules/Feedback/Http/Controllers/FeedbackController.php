<?php

namespace App\Modules\Feedback\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Beneficiaries\Http\Controllers\HouseholdController;
use App\Modules\Core\Support\Audit;
use App\Modules\Feedback\Actions\ManageFeedbackCase;
use App\Modules\Feedback\Actions\RegisterFeedbackCase;
use App\Modules\Feedback\Enums\FeedbackStatus;
use App\Modules\Feedback\Http\Requests\FeedbackRequest;
use App\Modules\Feedback\Http\Resources\FeedbackCaseResource;
use App\Modules\Feedback\Models\FeedbackCase;
use App\Modules\Organisation\Models\Office;
use App\Modules\Programmes\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeedbackController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('feedback.create') || FeedbackCase::levelsFor($user), 403);
        $filters = $request->only(['search', 'status', 'category', 'sensitivity', 'overdue']);

        $query = FeedbackCase::visibleTo($user)->with(['assignee', 'office'])
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where('reference', 'like', '%'.trim($v).'%'))
            ->when(($filters['status'] ?? null) === 'open', fn ($q) => $q->open())
            ->when(in_array($filters['status'] ?? null, array_column(FeedbackStatus::cases(), 'value'), true), fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($filters['sensitivity'] ?? null, fn ($q, $v) => $q->where('sensitivity', $v))
            ->when($filters['overdue'] ?? null, fn ($q) => $q->overdue())
            ->orderByRaw("case when status in ('received','acknowledged','in_progress') then 0 else 1 end")
            ->orderBy('resolve_due_at');

        return Inertia::render('Feedback/Index', [
            'cases' => FeedbackCaseResource::collection($query->paginate(20)->withQueryString()),
            'filters' => $filters,
            'options' => self::options($user),
            'can' => ['create' => $user->can('feedback.create')],
        ]);
    }

    public function create(Request $request): Response
    {
        abort_unless($request->user()->can('feedback.create'), 403);
        $user = $request->user();

        return Inertia::render('Feedback/Form', [
            'options' => self::options($user) + [
                'offices' => Office::whereIn('id', $user->visibleOfficeIds())->where('type', '!=', 'hq')->get()->map(fn ($o) => ['value' => $o->id, 'label' => $o->name]),
                'projects' => Project::visibleTo($user)->orderBy('code')->get()->map(fn ($p) => ['value' => $p->ulid, 'label' => "{$p->code} — {$p->name}"]),
                'staff' => User::whereIn('office_id', $user->visibleOfficeIds())->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['value' => $u->id, 'label' => $u->name]),
            ],
            'defaultOffice' => $user->office_id,
        ]);
    }

    public function store(FeedbackRequest $request, RegisterFeedbackCase $action): RedirectResponse
    {
        $data = $request->validated();
        $data['project_id'] = self::projectId($request);
        $case = $action->handle($data, $request->user());

        // The person who logged a restricted case does not keep access to it.
        return $case->canBeSeenBy($request->user())
            ? to_route('feedback.show', $case)->with('success', __('messages.feedback_received', ['reference' => $case->reference]))
            : to_route('feedback.index')->with('success', __('messages.feedback_received_restricted', ['reference' => $case->reference]));
    }

    public function show(Request $request, FeedbackCase $case): Response
    {
        $user = $request->user();
        abort_unless($case->canBeSeenBy($user), 404);
        if ($case->sensitivity === 'restricted') {
            Audit::record('feedback.restricted_viewed', $case); // every view of a restricted case is logged (CFM-R7)
        }
        $case->load(['office', 'project', 'household', 'assignee', 'concerned', 'creator', 'updates.user']);
        $manage = $case->canBeManagedBy($user);

        return Inertia::render('Feedback/Show', [
            'feedback' => (new FeedbackCaseResource($case))->additional(['detail' => true]),
            'timeline' => $case->updates->map(fn ($u) => [
                'id' => $u->id, 'type' => $u->type, 'status' => $u->status,
                'status_label' => $u->status ? __('fstatus.'.$u->status) : null,
                'body' => $u->body, 'user' => $u->user?->name, 'at' => $u->created_at?->toIso8601String(),
            ]),
            'assignees' => $manage ? self::assigneesFor($case) : [],
            'can' => [
                'manage' => $manage,
                'transitions' => $manage ? $case->status->availableTransitions() : [],
                'reveal' => $user->can('feedback.contact.reveal') && ! $case->anonymous && ($case->complainant_name || $case->complainant_phone),
            ],
        ]);
    }

    public function transition(Request $request, FeedbackCase $case, string $transition, ManageFeedbackCase $action): RedirectResponse
    {
        abort_unless($case->canBeSeenBy($request->user()), 404);
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
            'resolution' => ['nullable', 'string', 'max:5000'],
            'complainant_informed' => ['nullable', 'boolean'],
        ]);
        $action->transition($case, $transition, $request->user(), $data);

        return back()->with('success', __('messages.saved'));
    }

    public function assign(Request $request, FeedbackCase $case, ManageFeedbackCase $action): RedirectResponse
    {
        abort_unless($case->canBeSeenBy($request->user()), 404);
        $assignee = User::findOrFail($request->validate(['user_id' => ['required', 'integer']])['user_id']);
        $action->assign($case, $assignee, $request->user());

        return back()->with('success', __('messages.saved'));
    }

    public function refer(Request $request, FeedbackCase $case, ManageFeedbackCase $action): RedirectResponse
    {
        abort_unless($case->canBeSeenBy($request->user()), 404);
        $data = $request->validate(['referred_to' => ['required', 'string', 'max:150'], 'note' => ['nullable', 'string', 'max:2000']]);
        $action->refer($case, $data['referred_to'], $data['note'] ?? null, $request->user());

        return back()->with('success', __('messages.saved'));
    }

    public function note(Request $request, FeedbackCase $case, ManageFeedbackCase $action): RedirectResponse
    {
        abort_unless($case->canBeSeenBy($request->user()), 404);
        $action->note($case, $request->validate(['body' => ['required', 'string', 'max:2000']])['body'], $request->user());

        return back()->with('success', __('messages.saved'));
    }

    /** Reveal the complainant's contact details; every reveal is logged. */
    public function reveal(Request $request, FeedbackCase $case): JsonResponse
    {
        abort_unless($case->canBeSeenBy($request->user()), 404);
        abort_unless($request->user()->can('feedback.contact.reveal'), 403);
        Audit::record('feedback.contact_revealed', $case);

        return response()->json(['name' => $case->complainant_name, 'phone' => $case->complainant_phone]);
    }

    public static function options(User $user): array
    {
        $map = fn (array $values, string $prefix) => collect($values)->map(fn ($v) => ['value' => $v, 'label' => __("{$prefix}.{$v}")])->values();
        $levels = FeedbackCase::levelsFor($user);

        return [
            'channels' => $map(config('aid.feedback.channels'), 'channel'),
            'categories' => collect(config('aid.feedback.categories'))->map(fn ($c, $key) => ['value' => $key, 'label' => __('category.'.$key), 'sensitivity' => $c[0]])->values(),
            'statuses' => $map(array_column(FeedbackStatus::cases(), 'value'), 'fstatus'),
            'sensitivities' => $map($levels, 'sensitivity'),
            'priorities' => $map(FeedbackRequest::PRIORITIES, 'priority'),
            'age_groups' => $map(FeedbackRequest::AGE_GROUPS, 'age_group'),
            'governorates' => HouseholdController::governorateOptions(),
        ];
    }

    public static function projectId(Request $request): ?int
    {
        if (! $request->filled('project_id')) {
            return null;
        }

        return Project::visibleTo($request->user())->where('ulid', $request->input('project_id'))->firstOrFail()->id;
    }

    private static function assigneesFor(FeedbackCase $case): array
    {
        $permission = $case->sensitivity === 'restricted' ? 'feedback.restricted.manage' : 'feedback.manage';

        return User::permission($permission)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->canSeeOffice($case->office_id) && $u->id !== $case->concerned_user_id)
            ->map(fn ($u) => ['value' => $u->id, 'label' => $u->name])->values()->all();
    }
}
