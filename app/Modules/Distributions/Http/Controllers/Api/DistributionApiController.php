<?php

namespace App\Modules\Distributions\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Distributions\Actions\GenerateRecipientList;
use App\Modules\Distributions\Actions\RecordReceipt;
use App\Modules\Distributions\Actions\SaveDistribution;
use App\Modules\Distributions\Actions\TransitionDistribution;
use App\Modules\Distributions\Http\Controllers\DistributionAccess;
use App\Modules\Distributions\Http\Requests\DistributionRequest;
use App\Modules\Distributions\Http\Resources\DistributionResource;
use App\Modules\Distributions\Http\Resources\RecipientResource;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Programmes\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DistributionApiController extends Controller
{
    use DistributionAccess;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->need($request->user(), 'distributions.view', 'distributions:read');
        $filter = (array) $request->input('filter', []);
        $query = $this->withStats(Distribution::visibleTo($request->user())->with('project'))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['modality'] ?? null, fn ($q, $v) => $q->where('modality', $v))
            ->when($filter['project_id'] ?? null, fn ($q, $v) => $q->whereHas('project', fn ($p) => $p->where('ulid', $v)))
            ->latest('planned_date');

        return DistributionResource::collection($query->paginate(min((int) $request->input('per_page', 25), 100)));
    }

    public function store(DistributionRequest $request, SaveDistribution $action): JsonResponse
    {
        $this->need($request->user(), 'distributions.manage', 'distributions:write');
        $project = Project::visibleTo($request->user())->where('ulid', $request->validate(['project_id' => 'required|string'])['project_id'])->firstOrFail();
        $distribution = $action->create($project->load('office'), $request->validated(), $request->user()->id)->load('project');

        return (new DistributionResource($distribution))->response()->setStatusCode(201)
            ->header('Location', route('api.v1.distributions.show', $distribution));
    }

    public function show(Request $request, Distribution $distribution): DistributionResource
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.view', 'distributions:read');

        return new DistributionResource($this->withStats(Distribution::whereKey($distribution->id)->with('project'))->first());
    }

    public function update(DistributionRequest $request, Distribution $distribution, SaveDistribution $action): DistributionResource
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.manage', 'distributions:write');

        return new DistributionResource($action->update($distribution, $request->validated())->load('project'));
    }

    public function generate(Request $request, Distribution $distribution, GenerateRecipientList $action): JsonResponse
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.manage', 'distributions:write');

        return response()->json(['recipients' => $action->handle($distribution, (int) $request->input('min_score', 0), $this->targetGovernorate($request))]);
    }

    public function transition(Request $request, Distribution $distribution, string $transition, TransitionDistribution $action): DistributionResource
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.lifecycle', 'distributions:write');

        return new DistributionResource($action->handle($distribution, $transition, $request->input('reason'))->load('project'));
    }

    public function recipients(Request $request, Distribution $distribution): AnonymousResourceCollection
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.view', 'distributions:read');

        return RecipientResource::collection($distribution->recipients()->with('household')
            ->whereHas('household', fn ($h) => $h->whereIn('office_id', $request->user()->visibleOfficeIds()))
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v))
            ->orderBy('id')->paginate(min((int) $request->input('per_page', 25), 100)));
    }

    /** POST /api/v1/distributions/{id}/redeem — used by a distribution-point or cash-agent app. */
    public function redeem(Request $request, Distribution $distribution, RecordReceipt $action): RecipientResource
    {
        $this->inScope($request->user(), $distribution);
        $this->need($request->user(), 'distributions.receipts.record', 'distributions:write');
        $data = $request->validate(['code' => 'required|string|max:20', 'proxy_name' => 'nullable|string|max:100']);

        return new RecipientResource($action->byCode($distribution, $data['code'], $request->user()->id, 'api', $data['proxy_name'] ?? null)->load('household'));
    }

    private function targetGovernorate(Request $request): ?string
    {
        $request->validate(['governorate' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(config('aid.governorates')))]]);

        return $request->input('governorate') ?: null;
    }
}
