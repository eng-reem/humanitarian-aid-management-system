<?php

namespace App\Modules\Beneficiaries\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Support\Audit;
use App\Modules\Core\Support\BlindIndex;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Feedback\Models\FeedbackCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Help desk / hotline: "Am I registered? When is my next distribution?"
 * Searched by phone, ID number or household reference. The searched value is sent in
 * the request body (never in the URL) and is not written to the audit log.
 */
class LookupController extends Controller
{
    public function page(Request $request): Response
    {
        abort_unless($request->user()->can('beneficiaries.lookup'), 403);

        return Inertia::render('Lookup/Index');
    }

    public function search(Request $request, BlindIndex $index): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('beneficiaries.lookup'), 403);
        $value = trim($request->validate(['q' => ['required', 'string', 'min:4', 'max:30']])['q']);

        $query = Household::query()->where('status', 'active');
        if (preg_match('/^HH-/i', $value)) {
            $type = 'reference';
            $query->where('reference', strtoupper($value));
        } elseif (preg_match('/^\d{9}$/', $value)) {
            $type = 'national_id';
            $query->where('national_id_index', $index->hash('ben.national_id', BlindIndex::normaliseId($value)));
        } else {
            $type = 'phone';
            $hash = $index->hash('ben.phone', BlindIndex::normalisePhone($value));
            abort_unless($hash, 422, __('errors.phone_format'));
            $query->where('phone_index', $hash);
        }
        $found = $query->with('office')->limit(5)->get();
        $visible = $found->filter(fn ($h) => $user->canSeeOffice($h->office_id));
        Audit::record('household.lookup', null, ['by' => $type, 'found' => $found->count()]);

        return response()->json([
            'results' => $visible->map(fn ($h) => $this->card($h, $user))->values(),
            // Registered with an office the user cannot see: say where to refer, nothing more.
            'elsewhere' => $found->reject(fn ($h) => $user->canSeeOffice($h->office_id))->map(fn ($h) => $h->office->name)->unique()->values(),
        ]);
    }

    private function card(Household $h, $user): array
    {
        $pii = $user->can('beneficiaries.pii.view');
        $upcoming = $h->receipts()->where('status', 'listed')->with('distribution')
            ->whereHas('distribution', fn ($d) => $d->whereIn('status', [DistributionStatus::Planned, DistributionStatus::InProgress]))->get();

        return [
            'id' => $h->ulid,
            'reference' => $h->reference,
            'head_name' => $pii ? $h->head_name : HouseholdResource::mask($h->head_name),
            'size' => $h->size,
            'office' => $h->office->name,
            'location' => __('locality.'.$h->current_locality).' · '.__('governorate.'.$h->current_governorate),
            'displaced' => $h->displacement_status === 'displaced',
            'enrolments' => $h->enrolments()->with('project')->get()->map(fn ($e) => [
                'project' => $e->project->name, 'status' => $e->status->value, 'status_label' => __('enrolment.'.$e->status->value)]),
            'upcoming' => $upcoming->map(fn ($r) => [
                'distribution_id' => $r->distribution->ulid, 'recipient_id' => $r->ulid, 'code' => $r->distribution->code,
                'item' => __('modality.'.$r->distribution->modality->value), 'date' => $r->distribution->planned_date->toDateString(),
                'location' => $r->distribution->location, 'cash' => $r->distribution->modality->value === 'cash',
                'expires' => $r->distribution->codes_expire_at?->toDateString(), 'running' => $r->distribution->status === DistributionStatus::InProgress,
            ]),
            'last_received' => $h->receipts()->where('status', 'received')->with('distribution')->latest('received_at')->limit(3)->get()
                ->map(fn ($r) => ['item' => __('modality.'.$r->distribution->modality->value), 'code' => $r->distribution->code, 'at' => $r->received_at->toIso8601String()]),
            'open_cases' => FeedbackCase::visibleTo($user)->where('household_id', $h->id)->open()->count(),
            'sms_opt_out' => (bool) $h->sms_opt_out,
            'has_phone' => (bool) $h->phone,
            'can' => [
                'view' => $user->can('beneficiaries.view'),
                'resend' => $h->phone && ! $h->sms_opt_out && ($user->can('distributions.manage') || $user->can('distributions.receipts.record')),
                'complaint' => $user->can('feedback.create'),
            ],
        ];
    }
}
