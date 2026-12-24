<?php

namespace App\Modules\Beneficiaries\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Actions\ManageMembers;
use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Members of a household after registration: add, correct, record leaving, change the head,
 * and complete the list of a household registered with counts only.
 * Same controller and rules for the web (redirect back) and the API (JSON).
 */
class HouseholdMemberController extends Controller
{
    public function __construct(private ManageMembers $members) {}

    public function index(Request $request, Household $household): JsonResponse
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        Gate::authorize('view', $household);

        return response()->json(['data' => HouseholdResource::members($household, $request->user())]);
    }

    public function store(Request $request, Household $household): JsonResponse|RedirectResponse
    {
        $this->authorizeEdit($request, $household);
        $member = $this->members->add($household, $request->validate(self::rules()), $request->user()->id);

        return $this->done($request, $household, $member, 201);
    }

    public function update(Request $request, Household $household, HouseholdMember $member): JsonResponse|RedirectResponse
    {
        $this->authorizeEdit($request, $household, $member);
        $rules = self::rules();
        if ($member->is_head) {
            unset($rules['relationship']);
        }
        $this->members->update($household, $member, $request->validate($rules), $request->user()->id);

        return $this->done($request, $household, $member);
    }

    public function leave(Request $request, Household $household, HouseholdMember $member): JsonResponse|RedirectResponse
    {
        $this->authorizeEdit($request, $household, $member);
        $data = $request->validate([
            'reason' => ['required', Rule::in(config('aid.member_leave_reasons'))],
            'left_at' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$household->created_at->toDateString()],
        ]);
        $this->members->leave($household, $member, $data['reason'], $data['left_at'], $request->user()->id);

        return $this->done($request, $household, $member);
    }

    public function makeHead(Request $request, Household $household, HouseholdMember $member): JsonResponse|RedirectResponse
    {
        $this->authorizeEdit($request, $household, $member);
        $data = $request->validate(['former_head_relationship' => ['required', Rule::in(config('aid.relationships'))]]);
        $this->members->makeHead($household, $member, $data['former_head_relationship'], $request->user()->id);

        return $this->done($request, $household, $member);
    }

    public function complete(Request $request, Household $household): JsonResponse|RedirectResponse
    {
        $this->authorizeEdit($request, $household);
        $this->members->complete($household, $request->user()->id);

        return $this->done($request, $household);
    }

    public static function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'min:2', 'max:100'],
            'sex' => ['required', Rule::in(['f', 'm'])],
            'birth_year' => ['required', 'integer', 'min:'.(now()->year - 110), 'max:'.now()->year],
            'relationship' => ['required', Rule::in(config('aid.relationships'))],
            'disability' => ['nullable', 'boolean'],
            'chronic_illness' => ['nullable', 'boolean'],
            'pregnant_or_lactating' => ['nullable', 'boolean'],
        ];
    }

    private function authorizeEdit(Request $request, Household $household, ?HouseholdMember $member = null): void
    {
        abort_unless($request->user()->canSeeOffice($household->office_id), 404);
        abort_if($member && $member->household_id !== $household->id, 404);
        Gate::authorize('update', $household);
    }

    private function done(Request $request, Household $household, ?HouseholdMember $member = null, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->is('api/*')) {
            $household->refresh();

            return response()->json([
                'data' => $member ? collect(HouseholdResource::members($household, $request->user()))->firstWhere('id', $member->ulid) : null,
                'household' => (new HouseholdResource($household))->resolve($request),
            ], $status);
        }

        return back()->with('success', __('messages.saved'));
    }
}
