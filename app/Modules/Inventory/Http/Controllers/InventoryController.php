<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Inventory\Actions\StockLedger;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Reporting\Support\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('inventory.view'), 403);
        $items = InventoryItem::orderBy('id')->get();
        $warehouses = Warehouse::visibleTo($user)->with('office')->orderBy('code')->get();
        $balances = StockMovement::whereIn('warehouse_id', $warehouses->pluck('id'))
            ->selectRaw('warehouse_id, item_id, sum(quantity) as balance')->groupBy('warehouse_id', 'item_id')->get()
            ->groupBy('warehouse_id')->map(fn ($rows) => $rows->pluck('balance', 'item_id'));
        // Units needed by planned distributions that have not been supplied yet.
        $pipeline = Distribution::whereIn('status', ['planned', 'in_progress'])->where('modality', '!=', 'cash')
            ->whereHas('project', fn ($p) => $p->whereIn('office_id', $user->projectOfficeIds()))->get()
            ->groupBy(fn ($d) => $d->modality->value)
            ->map(fn ($ds) => $ds->sum(fn ($d) => max(0, StockLedger::required($d) - StockLedger::dispatched($d))));

        return Inertia::render('Inventory/Index', [
            'canCreate' => $user->can('inventory.warehouses.manage'),
            'items' => $items->map(fn ($i) => self::item($i, $pipeline[$i->modality] ?? 0)),
            'warehouses' => $warehouses->map(fn (Warehouse $w) => [
                'id' => $w->ulid, 'code' => $w->code, 'name' => $w->name, 'office' => $w->office->name,
                'location' => __('locality.'.$w->locality).' · '.__('governorate.'.$w->governorate), 'active' => $w->is_active,
                'balances' => $items->mapWithKeys(fn ($i) => [$i->code => (int) ($balances[$w->id][$i->id] ?? 0)]),
            ]),
        ]);
    }

    public function show(Request $request, Warehouse $warehouse): Response
    {
        $user = $request->user();
        $this->inScope($request, $warehouse, 'inventory.view');
        $filters = $request->only(['type', 'item']);
        $items = InventoryItem::orderBy('id')->get();
        $balances = $warehouse->balances();

        $movements = $warehouse->movements()->with(['item', 'distribution', 'creator'])
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filters['item'] ?? null, fn ($q, $v) => $q->whereHas('item', fn ($i) => $i->where('code', $v)))
            ->latest('occurred_at')->latest('id')->paginate(30)->withQueryString()
            ->through(fn (StockMovement $m) => [
                'id' => $m->ulid, 'type' => $m->type, 'type_label' => __('stock.type.'.$m->type), 'item' => $m->item->name,
                'quantity' => $m->quantity, 'reference' => $m->reference, 'source' => $m->source, 'note' => $m->note,
                'distribution' => $m->distribution ? ['id' => $m->distribution->ulid, 'code' => $m->distribution->code] : null,
                'by' => $m->creator?->name, 'at' => $m->occurred_at->toIso8601String(),
            ]);

        return Inertia::render('Inventory/Show', [
            'warehouse' => ['id' => $warehouse->ulid, 'code' => $warehouse->code, 'name' => $warehouse->name, 'office' => $warehouse->office->name,
                'location' => __('locality.'.$warehouse->locality).' · '.__('governorate.'.$warehouse->governorate), 'active' => $warehouse->is_active],
            'items' => $items->map(fn ($i) => self::item($i) + ['balance' => (int) ($balances[$i->id] ?? 0)]),
            'movements' => $movements,
            'filters' => $filters,
            'can' => ['manage' => $user->can('inventory.manage') && $warehouse->is_active, 'edit' => $user->can('inventory.warehouses.manage'), 'export' => $user->can('inventory.manage') || $user->can('reports.export')],
        ]);
    }

    public function receive(Request $request, Warehouse $warehouse, StockLedger $ledger): RedirectResponse
    {
        $this->inScope($request, $warehouse, 'inventory.manage');
        $data = $request->validate([
            'item' => ['required', Rule::exists('inventory_items', 'code')],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'reference' => ['required', 'string', 'max:60'],
            'source' => ['required', 'string', 'max:120'],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        $ledger->receive($warehouse, InventoryItem::where('code', $data['item'])->first(), (int) $data['quantity'], $request->user(),
            ['reference' => $data['reference'], 'source' => $data['source'], 'occurred_at' => isset($data['occurred_at']) ? now()->parse($data['occurred_at'])->setTimeFrom(now()) : now()]);

        return back()->with('success', __('stock.received'));
    }

    public function writeOff(Request $request, Warehouse $warehouse, StockLedger $ledger): RedirectResponse
    {
        $this->inScope($request, $warehouse, 'inventory.manage');
        $data = $request->validate([
            'item' => ['required', Rule::exists('inventory_items', 'code')],
            'type' => ['required', Rule::in(['loss', 'adjustment'])],
            'quantity' => ['required', 'integer', 'between:-100000,100000', 'not_in:0'],
            'note' => ['required', 'string', 'max:500'],
        ]);
        $ledger->writeOff($warehouse, InventoryItem::where('code', $data['item'])->first(), $data['type'], (int) $data['quantity'], $data['note'], $request->user());

        return back()->with('success', __('stock.recorded'));
    }

    public function dispatch(Request $request, Distribution $distribution, StockLedger $ledger): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canSeeProjectOffice($distribution->project->office_id), 404);
        abort_unless($user->can('inventory.manage'), 403);
        $data = $request->validate([
            'warehouse' => ['required', 'string'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'reference' => ['nullable', 'string', 'max:60'],
        ]);
        $warehouse = Warehouse::visibleTo($user)->where('ulid', $data['warehouse'])->firstOrFail();
        $movement = $ledger->dispatch($distribution, $warehouse, $user, isset($data['quantity']) ? (int) $data['quantity'] : null, $data['reference'] ?? null);

        return back()->with('success', __('stock.dispatched', ['quantity' => -$movement->quantity, 'warehouse' => $warehouse->code]));
    }

    public function export(Request $request, Warehouse $warehouse): StreamedResponse
    {
        $this->inScope($request, $warehouse, 'inventory.view');
        abort_unless($request->user()->can('inventory.manage') || $request->user()->can('reports.export'), 403);
        $rows = $warehouse->movements()->with(['item', 'distribution', 'creator'])->orderBy('occurred_at')->orderBy('id')->cursor()
            ->map(fn (StockMovement $m) => [$m->occurred_at->format('Y-m-d H:i'), __('stock.type.'.$m->type), $m->item->name, $m->quantity,
                $m->distribution?->code, $m->reference, $m->source, $m->note, $m->creator?->name]);

        \App\Modules\Core\Support\Audit::record('export.stock_ledger', $warehouse);

        return CsvExport::stream("stock-{$warehouse->code}", [__('audit.time'), __('stock.type'), __('stock.item'), __('stock.quantity'),
            __('report.round'), __('stock.reference'), __('stock.source'), __('stock.note'), __('stock.by')], $rows);
    }

    private function inScope(Request $request, Warehouse $warehouse, string $permission): void
    {
        abort_unless($request->user()->canSeeOffice($warehouse->office_id), 404);
        abort_unless($request->user()->can($permission), 403);
    }

    private static function item(InventoryItem $i, int $pipeline = 0): array
    {
        return ['code' => $i->code, 'name' => $i->name, 'unit' => __('stock.unit.'.$i->unit), 'low' => $i->low_stock_threshold, 'pipeline' => $pipeline];
    }
}
