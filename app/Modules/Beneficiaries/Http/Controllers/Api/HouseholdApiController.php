<?php

namespace App\Modules\Beneficiaries\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Actions\ManageEnrolment;
use App\Modules\Beneficiaries\Actions\RegisterHousehold;
use App\Modules\Beneficiaries\Http\Requests\HouseholdRequest;
use App\Modules\Beneficiaries\Http\Resources\EnrolmentResource;
use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use App\Modules\Beneficiaries\Models\Enrolment;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Queries\HouseholdIndexQuery;
use App\Modules\Core\Support\Audit;
use App\Modules\Programmes\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class HouseholdApiController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Household::class);

        return HouseholdResource::collection(HouseholdIndexQuery::for($request->user(), (array) $request->input('filter', []), $request->input('sort'))
            ->paginate(min((int) $request->input('per_page', 25), 100)));
    }

    public function store(HouseholdRequest $request, RegisterHousehold $action): JsonResponse
    {
        Gate::authorize('create', Household::class);
        $household = $action->create($request->validated(), $request->user()->id);

        return (new HouseholdResource($household))->response()->setStatusCode(201)
            ->header('Location', route('api.v1.households.show', $household));
    }

    public function show(Request $request, Household $household): HouseholdResource
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        Gate::authorize('view', $household);

        return new HouseholdResource($household->load('office'));
    }

    public function update(HouseholdRequest $request, Household $household, RegisterHousehold $action): HouseholdResource
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        Gate::authorize('update', $household);

        return new HouseholdResource($action->update($household, $request->validated()));
    }

    public function reveal(Request $request, Household $household): JsonResponse
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        Gate::authorize('reveal', $household);
        $field = $request->validate(['field' => ['required', Rule::in(['phone', 'national_id'])]])['field'];
        Audit::record('household.revealed', $household, ['field' => $field]);

        return response()->json(['field' => $field, 'value' => $household->{$field}]);
    }

    public function duplicateCheck(Request $request, RegisterHousehold $action): JsonResponse
    {
        Gate::authorize('viewAny', Household::class);
        $data = $request->validate(['phone' => 'nullable|string', 'national_id' => 'nullable|string']);

        return response()->json(['matches' => $action->duplicatesOf($data['phone'] ?? null, $data['national_id'] ?? null)]);
    }

    public function enrol(Request $request, ManageEnrolment $action): JsonResponse
    {
        abort_unless($request->user()->allows('beneficiaries.update', 'beneficiaries:write'), 403);
        $data = $request->validate(['project_id' => 'required|string', 'household_id' => 'required|string']);
        $project = Project::visibleTo($request->user())->where('ulid', $data['project_id'])->firstOrFail();
        $household = Household::visibleTo($request->user())->where('ulid', $data['household_id'])->firstOrFail();

        return (new EnrolmentResource($action->enrol($project, $household)->load('project')))->response()->setStatusCode(201);
    }

    public function verify(Request $request, Enrolment $enrolment, ManageEnrolment $action): EnrolmentResource
    {
        abort_unless($enrolment->project->office_id && $request->user()->canSeeProjectOffice($enrolment->project->office_id), 404);
        $data = $request->validate(['verified' => 'required|boolean', 'note' => 'nullable|string|max:255']);

        return new EnrolmentResource($action->verify($enrolment, $request->user(), $data['verified'], $data['note'] ?? null));
    }

    public function decide(Request $request, Enrolment $enrolment, ManageEnrolment $action): EnrolmentResource
    {
        abort_unless($request->user()->canSeeProjectOffice($enrolment->project->office_id), 404);
        $data = $request->validate(['eligible' => 'required|boolean', 'note' => 'nullable|string|max:255']);

        return new EnrolmentResource($action->decide($enrolment, $request->user(), $data['eligible'], $data['note'] ?? null));
    }
}
