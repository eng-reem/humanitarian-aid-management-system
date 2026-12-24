<?php

namespace App\Modules\Programmes\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Programmes\Actions\ManageGrants;
use App\Modules\Programmes\Http\Requests\DonorRequest;
use App\Modules\Programmes\Http\Requests\GrantRequest;
use App\Modules\Programmes\Http\Resources\DonorResource;
use App\Modules\Programmes\Http\Resources\GrantResource;
use App\Modules\Programmes\Models\Donor;
use App\Modules\Programmes\Models\Grant;
use App\Modules\Programmes\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Donors, grants and allocations (SRS §4.2): read with projects:read, write with projects:write.
 * Same request rules and Action as the web.
 */
class GrantApiController extends Controller
{
    public function __construct(private ManageGrants $grants) {}

    public function donors(Request $request): AnonymousResourceCollection
    {
        $this->canRead($request);

        return DonorResource::collection(Donor::withCount('grants')->orderBy('name')->paginate(min((int) $request->input('per_page', 50), 100)));
    }

    public function showDonor(Request $request, Donor $donor): DonorResource
    {
        $this->canRead($request);

        return new DonorResource($donor->loadCount('grants'));
    }

    public function storeDonor(DonorRequest $request): JsonResponse
    {
        return (new DonorResource($this->grants->saveDonor(null, $request->validated(), $request->user())))->response()->setStatusCode(201);
    }

    public function updateDonor(DonorRequest $request, Donor $donor): DonorResource
    {
        return new DonorResource($this->grants->saveDonor($donor, $request->validated(), $request->user()));
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->canRead($request);
        $grants = Grant::visibleTo($request->user())->with(['donor', 'office'])->withSum('allocations', 'amount')
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('filter.donor'), fn ($q, $v) => $q->whereHas('donor', fn ($d) => $d->where('ulid', $v)))
            ->orderBy('end_date')->paginate(min((int) $request->input('per_page', 25), 100));

        return GrantResource::collection($grants);
    }

    public function show(Request $request, Grant $grant): GrantResource
    {
        $this->visible($request, $grant);

        return new GrantResource($grant->load(['donor', 'office', 'reports']));
    }

    public function store(GrantRequest $request): JsonResponse
    {
        $grant = $this->grants->saveGrant(null, $request->validated(), $request->user());

        return (new GrantResource($grant->load(['donor', 'office'])))->response()->setStatusCode(201)
            ->header('Location', route('api.v1.grants.show', $grant));
    }

    public function update(GrantRequest $request, Grant $grant): GrantResource
    {
        $this->visible($request, $grant);

        return new GrantResource($this->grants->saveGrant($grant, $request->validated(), $request->user())->load(['donor', 'office']));
    }

    public function allocations(Request $request, Grant $grant): JsonResponse
    {
        $this->visible($request, $grant);

        return response()->json(['data' => $grant->allocations()->with('project')->get()->map(fn ($a) => [
            'project' => ['id' => $a->project->ulid, 'code' => $a->project->code],
            'amount' => (float) $a->amount, 'currency' => $grant->currency, 'amount_ils' => $grant->toShekels((float) $a->amount),
        ])]);
    }

    public function allocate(Request $request, Grant $grant): JsonResponse
    {
        abort_unless($request->user()->allows('projects.grants.manage', 'projects:write'), 403);
        $this->visible($request, $grant);
        $data = $request->validate(['project_id' => 'required|string', 'amount' => 'required|numeric|min:0.01|max:999999999999']);
        $project = Project::visibleTo($request->user())->where('ulid', $data['project_id'])->firstOrFail();
        $allocation = $this->grants->allocate($grant, $project, (float) $data['amount'], $request->user());

        return response()->json(['data' => [
            'project' => ['id' => $project->ulid, 'code' => $project->code],
            'amount' => (float) $allocation->amount, 'currency' => $grant->currency, 'amount_ils' => $grant->toShekels((float) $allocation->amount),
        ]], $allocation->wasRecentlyCreated ? 201 : 200);
    }

    private function canRead(Request $request): void
    {
        abort_unless($request->user()->allows('projects.view', 'projects:read'), 403);
    }

    private function visible(Request $request, Grant $grant): void
    {
        $this->canRead($request);
        abort_unless(Grant::visibleTo($request->user())->whereKey($grant->id)->exists(), 404);
    }
}
