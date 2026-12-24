<?php

namespace App\Modules\DataQuality\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use App\Modules\Beneficiaries\Models\Enrolment;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\DataQuality\Actions\DetectDuplicates;
use App\Modules\DataQuality\Actions\ReviewDuplicate;
use App\Modules\DataQuality\Models\DuplicateCandidate;
use App\Modules\Distributions\Models\Distribution;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DataQualityController extends Controller
{
    /** Data-quality checks: each is a live count within the user's scope, with a link to the records. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('data_quality.view'), 403);
        $households = fn () => Household::visibleTo($user)->where('status', 'active');
        $offices = $user->visibleOfficeIds();

        $checks = [
            ['key' => 'duplicates', 'severity' => 'high', 'count' => DuplicateCandidate::visibleTo($user)->where('status', 'pending')->count(), 'link' => '/data-quality/duplicates'],
            ['key' => 'double_assistance', 'severity' => 'high', 'count' => count($this->doubleAssistance($user)), 'link' => '/data-quality/duplicates?status=all'],
            ['key' => 'size_mismatch', 'severity' => 'medium', 'count' => $households()->whereNotNull('females')->whereNotNull('males')->whereRaw('females + males <> size')->count(), 'link' => '/households?issue=size_mismatch'],
            ['key' => 'no_shelter', 'severity' => 'medium', 'count' => $households()->where('displacement_status', 'displaced')->whereNull('shelter_type')->count(), 'link' => '/households?issue=no_shelter'],
            ['key' => 'no_member_list', 'severity' => 'low', 'count' => $households()->where('members_recorded', false)->where('status', 'active')->count(), 'link' => '/households?issue=no_member_list'],
            ['key' => 'missing_phone', 'severity' => 'low', 'count' => $households()->whereNull('phone_index')->count(), 'link' => '/households?issue=missing_phone'],
            ['key' => 'missing_id', 'severity' => 'low', 'count' => $households()->whereNull('national_id_index')->count(), 'link' => '/households?issue=missing_id'],
            ['key' => 'pending_verification', 'severity' => 'medium',
                'count' => Enrolment::where('status', 'pending_verification')->where('created_at', '<', now()->subDays(14))
                    ->whereHas('household', fn ($h) => $h->whereIn('office_id', $offices))->count(), 'link' => '/enrolments?status=pending_verification'],
            ['key' => 'eligible_never_assisted', 'severity' => 'medium',
                'count' => Enrolment::where('status', 'eligible')->where('decided_at', '<', now()->subDays(45))
                    ->whereHas('household', fn ($h) => $h->whereIn('office_id', $offices)->where('status', 'active'))
                    ->whereDoesntHave('household.receipts', fn ($r) => $r->where('status', 'received'))->count(), 'link' => null],
            ['key' => 'stale_distributions', 'severity' => 'medium',
                'count' => Distribution::visibleTo($user)->where('status', 'in_progress')->where('started_at', '<', now()->subDays(7))->count(), 'link' => '/distributions?status=in_progress'],
        ];

        return Inertia::render('DataQuality/Index', [
            'checks' => collect($checks)->map(fn ($c) => $c + ['label' => __('dq.'.$c['key']), 'hint' => __('dq.'.$c['key'].'_hint')]),
            'can' => ['review' => $user->can('data_quality.review')],
            'retention' => [
                'months' => (int) config('aid.retention_months'),
                'due_now' => \App\Modules\DataQuality\Actions\ApplyRetention::dueHouseholds()->whereIn('office_id', $user->visibleOfficeIds())->count(),
                'due_90' => \App\Modules\DataQuality\Actions\ApplyRetention::dueHouseholds(now()->addDays(90))->whereIn('office_id', $user->visibleOfficeIds())->count(),
                'cases_due' => \App\Modules\DataQuality\Actions\ApplyRetention::dueCases()->whereIn('office_id', $user->visibleOfficeIds())->count(),
                'erased' => Household::whereIn('office_id', $user->visibleOfficeIds())->where('status', 'anonymised')
                    ->selectRaw('anonymised_reason, count(*) as total')->groupBy('anonymised_reason')->pluck('total', 'anonymised_reason'),
            ],
        ]);
    }

    public function duplicates(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('data_quality.view'), 403);
        $status = $request->input('status', 'pending');
        $double = $this->doubleAssistance($user);

        $candidates = DuplicateCandidate::visibleTo($user)
            ->with([
                'householdA' => fn ($q) => $q->with('office')->withCount(['receipts as received_count' => fn ($r) => $r->where('status', 'received')]),
                'householdB' => fn ($q) => $q->with('office')->withCount(['receipts as received_count' => fn ($r) => $r->where('status', 'received')]),
                'decider',
            ])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('score')->orderBy('id')->paginate(15)->withQueryString()
            ->through(fn (DuplicateCandidate $c) => [
                'id' => $c->id, 'score' => $c->score, 'status' => $c->status, 'status_label' => __('dq.status.'.$c->status),
                'reasons' => collect($c->reasons)->map(fn ($r) => __('dq.reason.'.$r))->all(),
                'a' => $this->side($c->householdA, $user), 'b' => $this->side($c->householdB, $user),
                'kept' => $c->kept_household_id === $c->household_a_id ? 'a' : ($c->kept_household_id === $c->household_b_id ? 'b' : null),
                'double_assistance' => $double[$c->household_a_id.'-'.$c->household_b_id] ?? 0,
                'decided_by' => $c->decider?->name, 'decided_at' => $c->decided_at?->toIso8601String(), 'note' => $c->note,
            ]);

        return Inertia::render('DataQuality/Duplicates', [
            'candidates' => $candidates,
            'status' => $status,
            'can' => ['review' => $user->can('data_quality.review')],
        ]);
    }

    public function scan(Request $request, DetectDuplicates $action): RedirectResponse
    {
        abort_unless($request->user()->can('data_quality.review'), 403);

        return back()->with('success', __('dq.scan_done', ['count' => $action->run()]));
    }

    public function decide(Request $request, DuplicateCandidate $candidate, ReviewDuplicate $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->can('data_quality.review'), 403);
        abort_unless(DuplicateCandidate::visibleTo($user)->whereKey($candidate->id)->exists(), 404);
        $data = $request->validate([
            'decision' => ['required', 'in:not_duplicate,keep_a,keep_b,undo'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        match ($data['decision']) {
            'not_duplicate' => $action->notDuplicate($candidate, $user, $data['note'] ?? null),
            'keep_a' => $action->confirm($candidate, $candidate->householdA, $user, $data['note'] ?? null),
            'keep_b' => $action->confirm($candidate, $candidate->householdB, $user, $data['note'] ?? null),
            'undo' => $action->undo($candidate, $user),
        };

        return back()->with('success', __('messages.saved'));
    }

    private function side(Household $h, User $user): array
    {
        $pii = $user->can('beneficiaries.pii.view');

        return [
            'id' => $h->ulid, 'reference' => $h->reference, 'status' => $h->status,
            'head_name' => $pii ? $h->head_name : HouseholdResource::initials($h->head_name),
            'birth_year' => $h->head_birth_year, 'size' => $h->size,
            'phone_masked' => HouseholdResource::mask($h->phone), 'national_id_masked' => HouseholdResource::mask($h->national_id),
            'origin' => __('locality.'.$h->district).', '.__('governorate.'.$h->governorate),
            'current' => $h->current_locality ? __('locality.'.$h->current_locality).', '.__('governorate.'.$h->current_governorate) : null,
            'office' => $h->office?->name, 'registered' => $h->created_at?->toDateString(),
            'receipts' => $h->received_count ?? $h->receipts()->where('status', 'received')->count(),
        ];
    }

    /**
     * Pairs of candidate households that BOTH received assistance in the same distribution:
     * the costliest consequence of a duplicate. Returns ["a-b" => distributions].
     */
    private function doubleAssistance(User $user): array
    {
        $ids = DuplicateCandidate::visibleTo($user)->where('status', '!=', 'not_duplicate')->get(['household_a_id', 'household_b_id']);
        if ($ids->isEmpty()) {
            return [];
        }

        return DB::table('duplicate_candidates as c')
            ->join('distribution_recipients as ra', 'ra.household_id', '=', 'c.household_a_id')
            ->join('distribution_recipients as rb', fn ($j) => $j->on('rb.household_id', '=', 'c.household_b_id')->on('rb.distribution_id', '=', 'ra.distribution_id'))
            ->where('ra.status', 'received')->where('rb.status', 'received')->where('c.status', '!=', 'not_duplicate')
            ->whereIn('c.id', DuplicateCandidate::visibleTo($user)->select('id'))
            ->groupBy('c.household_a_id', 'c.household_b_id')
            ->selectRaw((DB::connection()->getDriverName() === 'sqlite'
                ? "c.household_a_id || '-' || c.household_b_id" : "CONCAT(c.household_a_id, '-', c.household_b_id)").' as k, count(*) as n')
            ->pluck('n', 'k')->map(fn ($n) => (int) $n)->all();
    }
}
