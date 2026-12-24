<?php

namespace App\Modules\Coordination\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Coordination\Actions\ExchangeLists;
use App\Modules\Coordination\Models\PartnerAssistance;
use App\Modules\Coordination\Models\PartnerImport;
use App\Modules\Coordination\Support\CoordinationHash;
use App\Modules\Reporting\Support\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CoordinationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('coordination.manage'), 403);
        $offices = $user->visibleOfficeIds();
        $window = (int) config('aid.coordination_window_days');

        // Our deliveries in the last 90 days that a partner also gave (same type, within the window).
        $overlaps = DB::table('partner_assistance as p')
            ->join('partner_imports as i', 'i.id', '=', 'p.import_id')
            ->join('distribution_recipients as r', 'r.household_id', '=', 'p.household_id')
            ->join('distributions as d', 'd.id', '=', 'r.distribution_id')
            ->join('households as h', 'h.id', '=', 'p.household_id')
            ->where('r.status', 'received')->where('r.received_at', '>=', now()->subDays(90))
            ->whereIn('h.office_id', $offices)
            ->whereRaw("p.assistance_type = case d.modality when 'food_parcel' then 'food' when 'hygiene_kit' then 'hygiene' when 'cash' then 'cash' else 'other' end")
            ->get(['i.partner_name', 'p.assistance_type', 'p.assisted_on', 'r.received_at', 'p.household_id'])
            ->filter(fn ($o) => abs(Carbon::parse($o->assisted_on)->diffInDays(Carbon::parse($o->received_at), false)) <= $window)
            ->groupBy(fn ($o) => $o->partner_name.'|'.$o->assistance_type)
            ->map(fn ($g, $key) => ['partner' => explode('|', $key)[0], 'type' => explode('|', $key)[1], 'households' => $g->unique('household_id')->count()])
            ->values();

        return Inertia::render('Coordination/Index', [
            'enabled' => CoordinationHash::enabled(),
            'window' => $window,
            'imports' => PartnerImport::with('importer')->latest()->limit(20)->get()->map(fn ($i) => [
                'id' => $i->ulid, 'partner' => $i->partner_name, 'rows' => $i->rows, 'matched' => $i->matched, 'rejected' => $i->rejected,
                'by' => $i->importer?->name, 'at' => $i->created_at->toIso8601String(),
            ]),
            'overlaps' => $overlaps,
            'coverage' => [
                'with_hash' => DB::table('households')->whereIn('office_id', $offices)->where('status', 'active')->whereNotNull('coordination_hash')->count(),
                'active' => DB::table('households')->whereIn('office_id', $offices)->where('status', 'active')->count(),
            ],
        ]);
    }

    public function export(Request $request, ExchangeLists $exchange): StreamedResponse
    {
        abort_unless($request->user()->can('coordination.manage'), 403);
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
        $rows = $exchange->exportRows($request->user(), Carbon::parse($data['from']), Carbon::parse($data['to']));

        return CsvExport::stream("coordination-{$data['from']}-{$data['to']}.csv", ExchangeLists::HEADINGS, $rows);
    }

    public function import(Request $request, ExchangeLists $exchange): RedirectResponse
    {
        abort_unless($request->user()->can('coordination.manage'), 403);
        $data = $request->validate([
            'partner' => ['required', 'string', 'max:150'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);
        $import = $exchange->import($data['file']->getRealPath(), $data['partner'], $request->user());

        return back()->with('success', __('coord.imported', ['rows' => $import->rows, 'matched' => $import->matched, 'rejected' => $import->rejected]));
    }

    public function destroy(Request $request, PartnerImport $import): RedirectResponse
    {
        abort_unless($request->user()->can('coordination.manage'), 403);
        \App\Modules\Core\Support\Audit::record('coordination.import_deleted', $import, ['partner' => $import->partner_name]);
        $import->delete();

        return back()->with('success', __('coord.deleted'));
    }

    /** Partner assistance recorded for one household, for its page and history. */
    public static function forHousehold(int $householdId): array
    {
        return PartnerAssistance::with('import')->where('household_id', $householdId)->orderByDesc('assisted_on')->limit(20)->get()
            ->map(fn ($p) => ['partner' => $p->import->partner_name, 'type' => $p->assistance_type, 'on' => $p->assisted_on->toDateString()])->all();
    }
}
