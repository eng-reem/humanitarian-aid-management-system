<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use App\Modules\Beneficiaries\Queries\HouseholdIndexQuery;
use App\Modules\Core\Support\Audit;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Feedback\Models\FeedbackCase;
use App\Modules\Reporting\Support\CsvExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Excel-ready exports. Phone numbers, ID numbers and redemption codes are never exported.
 * Names are exported only with both personal-data permissions; otherwise initials.
 * Every export is written to the audit log with its filters and row count.
 */
class ExportController extends Controller
{
    public function households(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->can('reports.export') && $user->can('beneficiaries.view'), 403);
        $filters = $request->only(['search', 'governorate', 'origin', 'displacement', 'status', 'min_score']);
        $names = $user->can('beneficiaries.pii.view') && $user->can('beneficiaries.pii.export');
        $query = HouseholdIndexQuery::for($user, $filters, 'reference');
        Audit::record('export.households', null, ['filters' => $filters, 'rows' => (clone $query)->count(), 'names' => $names]);

        $label = fn (string $prefix, ?string $v) => $v ? __("{$prefix}.{$v}") : '';
        $rows = (function () use ($query, $names, $label) {
            foreach ($query->lazy(500) as $h) {
                yield [
                    $h->reference, $names ? $h->head_name : HouseholdResource::initials($h->head_name), __('household.'.$h->head_gender),
                    now()->year - $h->head_birth_year, $h->size, $h->females, $h->males, $h->children_under_5, $h->elderly, $h->disabled_members,
                    $h->vulnerability_score, $label('governorate', $h->governorate), $label('locality', $h->district),
                    $label('displacement', $h->displacement_status), $label('governorate', $h->current_governorate), $label('locality', $h->current_locality),
                    $label('shelter', $h->shelter_type), $h->shelter_name, $h->displaced_since?->toDateString(), $h->office?->name, $h->status,
                    $h->created_at?->toDateString(),
                ];
            }
        })();

        return CsvExport::stream('households', [
            __('household.reference'), __('household.head'), __('household.gender'), __('household.age'), __('household.size'),
            __('household.females'), __('household.males'), __('household.children_under_5'), __('household.elderly'), __('household.disabled'),
            __('household.score'), __('household.origin_governorate'), __('household.origin_locality'), __('household.displacement_status'),
            __('household.current_governorate'), __('household.current_locality'), __('household.shelter_type'), __('household.shelter_name'),
            __('household.displaced_since'), __('project.office'), __('ui.status'), __('feedback.received_at'),
        ], $rows);
    }

    /** Distribution list for the field team: who is on the list and whether they received. No codes. */
    public function recipients(Request $request, Distribution $distribution): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->canSeeProjectOffice($distribution->project->office_id), 404);
        abort_unless($user->can('distributions.manage') || $user->can('reports.export'), 403);
        $names = $user->can('beneficiaries.pii.view');
        $query = $distribution->recipients()->with(['household.office', 'receiver'])
            ->whereHas('household', fn ($h) => $h->whereIn('office_id', $user->visibleOfficeIds()))->orderBy('id');
        Audit::record('export.recipients', $distribution, ['rows' => (clone $query)->count(), 'names' => $names]);

        $rows = (function () use ($query, $names) {
            foreach ($query->lazy(500) as $r) {
                $h = $r->household;
                yield [
                    $h->reference, $names ? $h->head_name : HouseholdResource::initials($h->head_name), $h->size,
                    $h->current_governorate ? __('governorate.'.$h->current_governorate) : '', $h->current_locality ? __('locality.'.$h->current_locality) : '',
                    $h->shelter_name, $r->quantity, $r->amount, __('recipient.'.$r->status->value), $r->received_at?->format('Y-m-d H:i'),
                    $r->receiver?->name, $r->receipt_channel, $r->proxy_name,
                ];
            }
        })();

        return CsvExport::stream($distribution->code, [
            __('household.reference'), __('household.head'), __('household.size'), __('household.current_governorate'), __('household.current_locality'),
            __('household.shelter_name'), __('distribution.quantity'), __('distribution.amount'), __('ui.status'), __('distribution.received_at'),
            __('distribution.received_by'), __('distribution.channel'), __('distribution.proxy'),
        ], $rows);
    }

    /** Case register without descriptions or contact details. */
    public function feedback(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless(FeedbackCase::levelsFor($user), 403);
        $query = FeedbackCase::visibleTo($user)->with(['assignee', 'office'])->orderBy('id');
        Audit::record('export.feedback', null, ['rows' => (clone $query)->count()]);

        $rows = (function () use ($query) {
            foreach ($query->lazy(500) as $c) {
                yield [
                    $c->reference, $c->created_at->toDateString(), __('channel.'.$c->channel), __('category.'.$c->category),
                    __('sensitivity.'.$c->sensitivity), __('priority.'.$c->priority), __('fstatus.'.$c->status->value),
                    $c->governorate ? __('governorate.'.$c->governorate) : '', $c->office?->name, $c->assignee?->name,
                    $c->resolve_due_at?->toDateString(), $c->resolved_at?->toDateString(),
                    $c->resolved_at ? ($c->resolved_at->lte($c->resolve_due_at) ? __('feedback.informed_yes') : __('feedback.informed_no')) : '',
                ];
            }
        })();

        return CsvExport::stream('feedback', [
            __('household.reference'), __('feedback.received_at'), __('feedback.channel'), __('feedback.category'), __('feedback.sensitivity'),
            __('feedback.priority'), __('feedback.status'), __('feedback.governorate'), __('feedback.office'), __('feedback.assignee'),
            __('feedback.resolve_due'), __('fstatus.resolved'), __('feedback.on_time'),
        ], $rows);
    }
}
