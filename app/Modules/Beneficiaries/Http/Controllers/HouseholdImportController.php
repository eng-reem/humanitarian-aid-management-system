<?php

namespace App\Modules\Beneficiaries\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Actions\ImportHouseholds;
use App\Modules\Beneficiaries\Models\HouseholdImport;
use App\Modules\Organisation\Models\Office;
use App\Modules\Reporting\Support\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HouseholdImportController extends Controller
{
    public function create(Request $request): Response
    {
        $user = $this->authorizeImport($request);

        return Inertia::render('Households/Import', [
            'offices' => $this->offices($user),
            'recent' => HouseholdImport::whereIn('office_id', $user->visibleOfficeIds())->with(['office', 'user'])->latest('id')->limit(10)->get()
                ->map(fn ($i) => self::summary($i)),
            'guide' => [
                'governorates' => collect(config('aid.governorates'))->map(fn ($locs, $g) => [
                    'name' => __('governorate.'.$g), 'origin_only' => in_array($g, config('aid.inaccessible_governorates'), true),
                    'localities' => collect($locs)->map(fn ($l) => __('locality.'.$l))->values(),
                ])->values(),
                'shelters' => collect(config('aid.shelter_types'))->map(fn ($s) => __('shelter.'.$s))->values(),
                'max_rows' => ImportHouseholds::MAX_ROWS,
            ],
        ]);
    }

    public function template(Request $request): StreamedResponse
    {
        $this->authorizeImport($request);
        [$header, $example] = ImportHouseholds::template();

        return CsvExport::stream('households-template', $header, [$example]);
    }

    public function store(Request $request, ImportHouseholds $action): RedirectResponse
    {
        $user = $this->authorizeImport($request);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
            'office_id' => ['required', 'integer', Rule::in($this->offices($user)->pluck('value'))],
        ]);
        $import = $action->check($request->file('file'), (int) $data['office_id'], $user);

        return to_route('households.import.show', $import);
    }

    public function show(Request $request, HouseholdImport $import): Response
    {
        $this->authorizeImport($request, $import);

        return Inertia::render('Households/ImportReview', [
            'import' => self::summary($import->load(['office', 'user'])) + ['issues' => $import->issues ?? [], 'open' => $import->isOpen()],
        ]);
    }

    public function confirm(Request $request, HouseholdImport $import, ImportHouseholds $action): RedirectResponse
    {
        $this->authorizeImport($request, $import);
        abort_unless($import->user_id === $request->user()->id, 403); // only the person who checked the file
        $action->import($import, $request->user());

        return to_route('households.import.show', $import)->with('success', __('import.done', ['count' => $import->imported_count]));
    }

    public function discard(Request $request, HouseholdImport $import, ImportHouseholds $action): RedirectResponse
    {
        $this->authorizeImport($request, $import);
        if ($import->status === 'checked') {
            $action->discard($import);
        }

        return to_route('households.import.create');
    }

    private function authorizeImport(Request $request, ?HouseholdImport $import = null)
    {
        $user = $request->user();
        abort_unless($user->can('beneficiaries.register'), 403);
        if ($import) {
            abort_unless($user->canSeeOffice($import->office_id), 404);
        }

        return $user;
    }

    /** Households are registered by field offices. */
    private function offices($user)
    {
        return Office::whereIn('id', $user->visibleOfficeIds())->where('type', 'field')->orderBy('code')->get()
            ->map(fn ($o) => ['value' => $o->id, 'label' => $o->name]);
    }

    private static function summary(HouseholdImport $i): array
    {
        $status = $i->status === 'checked' && ! $i->isOpen() ? 'expired' : $i->status;

        return ['id' => $i->ulid, 'filename' => $i->filename, 'office' => $i->office?->name, 'by' => $i->user?->name,
            'status' => $status, 'status_label' => __('import.status.'.$status), 'total' => $i->total, 'valid' => $i->valid_count,
            'errors' => $i->error_count, 'duplicates' => $i->duplicate_count, 'imported' => $i->imported_count,
            'at' => $i->created_at->toIso8601String()];
    }
}
