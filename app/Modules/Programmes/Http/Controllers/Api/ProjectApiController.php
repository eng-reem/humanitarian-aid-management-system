<?php

namespace App\Modules\Programmes\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Programmes\Actions\SaveProject;
use App\Modules\Programmes\Actions\TransitionProject;
use App\Modules\Programmes\Http\Requests\ProjectRequest;
use App\Modules\Programmes\Http\Resources\ProjectResource;
use App\Modules\Programmes\Models\Project;
use App\Modules\Programmes\Queries\ProjectIndexQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** API channel: same Actions, Query and FormRequest as the web controller; JSON out. */
class ProjectApiController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Project::class);
        $perPage = min((int) $request->input('per_page', 25), 100);

        return ProjectResource::collection(
            ProjectIndexQuery::for($request->user(), (array) $request->input('filter', []), $request->input('sort'))->paginate($perPage)
        );
    }

    public function store(ProjectRequest $request, SaveProject $action): JsonResponse
    {
        Gate::authorize('create', Project::class);
        $project = $action->create($request->validated(), $request->user()->id)->load('office');

        return (new ProjectResource($project))->response()->setStatusCode(201)
            ->header('Location', route('api.v1.projects.show', $project));
    }

    public function show(Request $request, Project $project): ProjectResource
    {
        abort_unless($request->user()->canSeeProjectOffice($project->office_id), 404);
        Gate::authorize('view', $project);

        return new ProjectResource($project->load('office')->loadCount(['enrolments', 'distributions']));
    }

    public function update(ProjectRequest $request, Project $project, SaveProject $action): ProjectResource
    {
        abort_unless($request->user()->canSeeProjectOffice($project->office_id), 404);
        Gate::authorize('update', $project);

        return new ProjectResource($action->update($project, $request->validated())->load('office'));
    }

    public function transition(Request $request, Project $project, string $transition, TransitionProject $action): ProjectResource
    {
        abort_unless($request->user()->canSeeProjectOffice($project->office_id), 404);

        return new ProjectResource($action->handle($project, $transition, $request->user(), $request->input('reason'))->load('office'));
    }
}
