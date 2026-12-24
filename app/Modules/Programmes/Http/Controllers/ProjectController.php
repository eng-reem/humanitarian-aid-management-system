<?php

namespace App\Modules\Programmes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Distributions\Http\Resources\DistributionResource;
use App\Modules\Organisation\Models\Office;
use App\Modules\Programmes\Actions\SaveProject;
use App\Modules\Programmes\Actions\TransitionProject;
use App\Modules\Programmes\Enums\ProjectStatus;
use App\Modules\Programmes\Enums\Sector;
use App\Modules\Programmes\Http\Requests\ProjectRequest;
use App\Modules\Programmes\Http\Resources\ProjectResource;
use App\Modules\Programmes\Models\Project;
use App\Modules\Programmes\Queries\ProjectIndexQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Web channel: returns Inertia pages. Business logic lives in the Actions. */
class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Project::class);
        $filters = $request->only(['search', 'status', 'sector', 'donor']);

        return Inertia::render('Projects/Index', [
            'projects' => ProjectResource::collection(ProjectIndexQuery::for($request->user(), $filters)->paginate(15)->withQueryString()),
            'filters' => $filters,
            'options' => $this->options($request),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Project::class);

        return Inertia::render('Projects/Form', ['project' => null, 'options' => $this->options($request)]);
    }

    public function store(ProjectRequest $request, SaveProject $action): RedirectResponse
    {
        Gate::authorize('create', Project::class);
        $project = $action->create($request->validated(), $request->user()->id);

        return to_route('projects.show', $project)->with('success', __('messages.saved'));
    }

    public function show(Request $request, Project $project): Response
    {
        abort_unless($request->user()->canSeeProjectOffice($project->office_id), 404);
        Gate::authorize('view', $project);
        $project->load(['office', 'allocations.grant.donor'])->loadCount(['enrolments', 'distributions']);

        return Inertia::render('Projects/Show', [
            'project' => new ProjectResource($project),
            'distributions' => DistributionResource::collection($project->distributions()->latest('planned_date')->get()),
            'targets' => [
                'items' => \App\Modules\Programmes\Queries\ProjectIndicators::for($project),
                'elapsed' => \App\Modules\Programmes\Queries\ProjectIndicators::elapsedShare($project),
                'values' => $project->targets()->pluck('target', 'indicator')->map(fn ($v) => (float) $v),
                'catalogue' => collect(config('aid.indicators'))->map(fn ($def, $key) => ['value' => $key, 'label' => __("indicator.{$key}"), 'type' => $def['type'], 'unit' => $def['unit'] ?? null])->values(),
                'editable' => $request->user()->can('update', $project) && ! in_array($project->status, [ProjectStatus::Closed, ProjectStatus::Cancelled], true),
            ],
            'funding' => \App\Modules\Programmes\Actions\ManageGrants::funding($project),
            'enrolmentStats' => $project->enrolments()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'can' => [
                'report' => $request->user()->can('reports.view'),
                'update' => $request->user()->can('update', $project),
                'transition' => $request->user()->can('projects.lifecycle') || $request->user()->can('projects.approve'),
                'grants' => $request->user()->can('projects.grants.manage'),
                'createDistribution' => $request->user()->can('distributions.manage') && $project->status === ProjectStatus::Active,
            ],
        ]);
    }

    /** Replaces the project's targets; an empty value removes that indicator. */
    public function targets(Request $request, Project $project): RedirectResponse
    {
        abort_unless($request->user()->canSeeProjectOffice($project->office_id), 404);
        Gate::authorize('update', $project);
        if (in_array($project->status, [ProjectStatus::Closed, ProjectStatus::Cancelled], true)) {
            return back()->with('error', __('errors.project_closed'));
        }
        $keys = array_keys(config('aid.indicators'));
        $data = $request->validate(['targets' => ['present', 'array'], 'targets.*' => ['nullable', 'numeric', 'min:0', 'max:9999999999']]);
        $data['targets'] = array_intersect_key($data['targets'], array_flip($keys));
        foreach ($data['targets'] as $key => $value) {
            if (config("aid.indicators.{$key}.type") === 'percent' && $value !== null && $value > 100) {
                return back()->withErrors(["targets.{$key}" => __('target.percent_max')]);
            }
        }
        $before = $project->targets()->pluck('target', 'indicator')->map(fn ($v) => (float) $v)->all();
        \Illuminate\Support\Facades\DB::transaction(function () use ($project, $data) {
            foreach ($data['targets'] as $key => $value) {
                $value === null || $value === ''
                    ? $project->targets()->where('indicator', $key)->delete()
                    : $project->targets()->updateOrCreate(['indicator' => $key], ['target' => $value]);
            }
        });
        \App\Modules\Core\Support\Audit::record('project.targets_updated', $project, ['before' => $before,
            'after' => $project->targets()->pluck('target', 'indicator')->map(fn ($v) => (float) $v)->all()]);

        return back()->with('success', __('messages.saved'));
    }

    public function edit(Request $request, Project $project): Response
    {
        abort_unless($request->user()->canSeeProjectOffice($project->office_id), 404);
        Gate::authorize('update', $project);

        return Inertia::render('Projects/Form', ['project' => new ProjectResource($project), 'options' => $this->options($request)]);
    }

    public function update(ProjectRequest $request, Project $project, SaveProject $action): RedirectResponse
    {
        abort_unless($request->user()->canSeeProjectOffice($project->office_id), 404);
        Gate::authorize('update', $project);
        $action->update($project, $request->validated());

        return to_route('projects.show', $project)->with('success', __('messages.saved'));
    }

    public function transition(Request $request, Project $project, string $transition, TransitionProject $action): RedirectResponse
    {
        abort_unless($request->user()->canSeeProjectOffice($project->office_id), 404);
        $action->handle($project, $transition, $request->user(), $request->input('reason'));

        return back()->with('success', __('messages.status_changed'));
    }

    private function options(Request $request): array
    {
        return [
            'statuses' => collect(ProjectStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => __('status.'.$s->value)]),
            'sectors' => collect(Sector::cases())->map(fn ($s) => ['value' => $s->value, 'label' => __('sector.'.$s->value)]),
            'offices' => Office::whereIn('id', $request->user()->visibleOfficeIds())->orderBy('id')->get()
                ->map(fn ($o) => ['value' => $o->id, 'label' => $o->name]),
            'donors' => \App\Modules\Programmes\Models\Donor::orderBy('name')->get()->map(fn ($d) => ['value' => $d->ulid, 'label' => $d->name]),
        ];
    }
}
