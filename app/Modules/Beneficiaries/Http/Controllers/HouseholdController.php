<?php

namespace App\Modules\Beneficiaries\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Actions\ManageEnrolment;
use App\Modules\Beneficiaries\Actions\RegisterHousehold;
use App\Modules\Beneficiaries\Http\Requests\HouseholdRequest;
use App\Modules\Beneficiaries\Http\Resources\EnrolmentResource;
use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Queries\HouseholdIndexQuery;
use App\Modules\Core\Support\Audit;
use App\Modules\Organisation\Models\Office;
use App\Modules\Programmes\Enums\ProjectStatus;
use App\Modules\Programmes\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HouseholdController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Household::class);
        $filters = $request->only(['search', 'governorate', 'origin', 'displacement', 'status', 'min_score', 'issue']);

        return Inertia::render('Households/Index', [
            'households' => HouseholdResource::collection(HouseholdIndexQuery::for($request->user(), $filters)->paginate(20)->withQueryString()),
            'filters' => $filters,
            'governorates' => self::governorateOptions(),
            'can' => ['create' => $request->user()->can('create', Household::class)],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Household::class);

        return Inertia::render('Households/Form', ['household' => null, 'offices' => $this->offices($request), 'geography' => self::geography(), 'shelters' => self::shelterOptions(), 'memberOptions' => self::memberOptions()]);
    }

    public function store(HouseholdRequest $request, RegisterHousehold $action): RedirectResponse
    {
        Gate::authorize('create', Household::class);
        $household = $action->create($request->validated(), $request->user()->id);

        return to_route('households.show', $household)->with('success', __('messages.saved'));
    }

    /** Consent withdrawn: erase the household's personal data now. The user types the reference to confirm. */
    public function anonymise(Request $request, Household $household, \App\Modules\DataQuality\Actions\AnonymiseHousehold $action): RedirectResponse
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        abort_unless($request->user()->can('beneficiaries.erase'), 403);
        $data = $request->validate([
            'confirm_reference' => ['required', 'in:'.$household->reference],
            'channel' => ['required', 'in:in_person,phone,written,other'],
        ], ['confirm_reference.in' => __('erase.reference_mismatch')]);
        $action->handle($household, 'consent_withdrawn', $request->user()->id, $data['channel']);

        return back()->with('success', __('erase.done'));
    }

    public function show(Request $request, Household $household): Response
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        Gate::authorize('view', $household);
        $household->load(['office', 'members']);

        return Inertia::render('Households/Show', [
            'household' => new HouseholdResource($household),
            'history' => \App\Modules\Beneficiaries\Queries\HouseholdHistory::for($household, $request->user()),
            'enrolments' => EnrolmentResource::collection($household->enrolments()->with(['project', 'verifier', 'decider'])->latest()->get()),
            'receipts' => $household->receipts()->with('distribution.project')->latest()->get()->map(fn ($r) => [
                'id' => $r->ulid,
                'distribution' => $r->distribution->title,
                'distribution_id' => $r->distribution->ulid,
                'modality' => $r->distribution->modality->value,
                'modality_label' => __('modality.'.$r->distribution->modality->value),
                'project' => $r->distribution->project->code,
                'status' => $r->status->value,
                'status_label' => __('recipient.'.$r->status->value),
                'received_at' => $r->received_at?->toIso8601String(),
            ]),
            'activeProjects' => Project::visibleTo($request->user())->where('status', ProjectStatus::Active)
                ->whereNotIn('id', $household->enrolments()->pluck('project_id'))->orderBy('code')->get(['ulid', 'code', 'name']),
            'can' => [
                'update' => $request->user()->can('update', $household),
                'reveal' => $request->user()->can('reveal', $household),
                'enrol' => $request->user()->can('update', $household),
                'erase' => $request->user()->can('beneficiaries.erase') && $household->status !== 'anonymised',
            ],
            'memberOptions' => self::memberOptions(),
        ]);
    }

    public function edit(Request $request, Household $household): Response
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        Gate::authorize('update', $household);

        return Inertia::render('Households/Form', [
            'household' => (new HouseholdResource($household))->resolve() + ['head_birth_year' => $household->head_birth_year, 'office_id' => $household->office_id, 'head_name_full' => $household->head_name],
            'offices' => $this->offices($request),
            'geography' => self::geography(),
            'shelters' => self::shelterOptions(),
            'memberOptions' => self::memberOptions(),
        ]);
    }

    public function update(HouseholdRequest $request, Household $household, RegisterHousehold $action): RedirectResponse
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        Gate::authorize('update', $household);
        $action->update($household, $request->validated());

        return to_route('households.show', $household)->with('success', __('messages.saved'));
    }

    /** Reveal one sensitive field; every reveal is written to the audit log (FR-BEN-14). */
    public function reveal(Request $request, Household $household): JsonResponse
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        Gate::authorize('reveal', $household);
        $field = $request->validate(['field' => ['required', Rule::in(['phone', 'national_id'])]])['field'];
        Audit::record('household.revealed', $household, ['field' => $field]);

        return response()->json(['field' => $field, 'value' => $household->{$field}]);
    }

    public function enrol(Request $request, Household $household, ManageEnrolment $action): RedirectResponse
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        Gate::authorize('update', $household);
        $project = Project::visibleTo($request->user())->where('ulid', $request->validate(['project_id' => 'required|string'])['project_id'])->firstOrFail();
        $action->enrol($project, $household);

        return back()->with('success', __('messages.enrolled'));
    }

    public static function governorateOptions(): array
    {
        return collect(array_keys(config('aid.governorates')))->map(fn ($g) => ['value' => $g, 'label' => __('governorate.'.$g)])->all();
    }

    /** Governorates with their localities, for the dependent selects in the form. */
    public static function geography(): array
    {
        $inaccessible = config('aid.inaccessible_governorates', []);

        return collect(config('aid.governorates'))->map(fn ($localities, $g) => [
            'value' => $g,
            'label' => __('governorate.'.$g),
            'accessible' => ! in_array($g, $inaccessible, true),
            'localities' => collect($localities)->map(fn ($l) => ['value' => $l, 'label' => __('locality.'.$l)])->all(),
        ])->values()->all();
    }

    /** Relationships and leave reasons, for the member forms. */
    public static function memberOptions(): array
    {
        return [
            'relationships' => collect(config('aid.relationships'))->map(fn ($r) => ['value' => $r, 'label' => __('relationship.'.$r)])->all(),
            'leave_reasons' => collect(config('aid.member_leave_reasons'))->map(fn ($r) => ['value' => $r, 'label' => __('member_left.'.$r)])->all(),
            'child_under' => \App\Modules\Beneficiaries\Actions\ManageMembers::CHILD_UNDER,
            'elderly_from' => \App\Modules\Beneficiaries\Actions\ManageMembers::ELDERLY_FROM,
        ];
    }

    public static function shelterOptions(): array
    {
        return collect(config('aid.shelter_types'))->map(fn ($s) => ['value' => $s, 'label' => __('shelter.'.$s)])->all();
    }

    private function offices(Request $request)
    {
        return Office::whereIn('id', $request->user()->visibleOfficeIds())->where('type', '!=', 'hq')->get()
            ->map(fn ($o) => ['value' => $o->id, 'label' => $o->name]);
    }
}
