<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Organisation\Models\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Opening, editing and closing warehouses. Closing needs an empty warehouse and no open distribution. */
class WarehouseController extends Controller
{
    public function create(Request $request): Response
    {
        $this->authorizeManage($request);

        return Inertia::render('Inventory/WarehouseForm', ['warehouse' => null, 'options' => $this->options($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);
        $warehouse = Warehouse::create($this->validated($request));
        Audit::record('warehouse.created', $warehouse);

        return to_route('inventory.show', $warehouse)->with('success', __('messages.saved'));
    }

    public function edit(Request $request, Warehouse $warehouse): Response
    {
        $this->authorizeManage($request, $warehouse);

        return Inertia::render('Inventory/WarehouseForm', [
            'warehouse' => ['id' => $warehouse->ulid, 'code' => $warehouse->code, 'name' => $warehouse->name, 'office_id' => $warehouse->office_id,
                'governorate' => $warehouse->governorate, 'locality' => $warehouse->locality, 'is_active' => $warehouse->is_active],
            'options' => $this->options($request),
        ]);
    }

    public function update(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $this->authorizeManage($request, $warehouse);
        $data = $this->validated($request, $warehouse);
        if ($warehouse->is_active && ! $data['is_active']) {
            if ($warehouse->balances()->filter()->isNotEmpty()) {
                throw new BusinessRuleException('warehouse_not_empty');
            }
            if ($warehouse->hasMany(\App\Modules\Distributions\Models\Distribution::class)->whereIn('status', ['planned', 'in_progress'])->exists()) {
                throw new BusinessRuleException('warehouse_open_distributions');
            }
        }
        $warehouse->update($data);
        Audit::record($warehouse->wasChanged('is_active') ? ($warehouse->is_active ? 'warehouse.reopened' : 'warehouse.closed') : 'warehouse.updated', $warehouse);

        return to_route('inventory.show', $warehouse)->with('success', __('messages.saved'));
    }

    private function validated(Request $request, ?Warehouse $warehouse = null): array
    {
        $offices = $this->options($request)['offices']->pluck('value');
        $governorates = Household::accessibleGovernorates();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9\-]+$/', Rule::unique('warehouses', 'code')->ignore($warehouse?->id)],
            'name' => ['required', 'string', 'max:120'],
            'office_id' => ['required', 'integer', Rule::in($offices)],
            'governorate' => ['required', Rule::in($governorates)],
            'locality' => ['required', Rule::in(config('aid.governorates.'.$request->input('governorate'), []))],
            'is_active' => ['boolean'],
        ]);

        return $data + ['is_active' => true];
    }

    private function authorizeManage(Request $request, ?Warehouse $warehouse = null): void
    {
        abort_unless($request->user()->can('inventory.warehouses.manage'), 403);
        if ($warehouse) {
            abort_unless($request->user()->canSeeOffice($warehouse->office_id), 404);
        }
    }

    private function options(Request $request): array
    {
        return [
            'offices' => Office::whereIn('id', $request->user()->visibleOfficeIds())->where('type', 'field')->orderBy('code')->get()
                ->map(fn ($o) => ['value' => $o->id, 'label' => $o->name]),
            'governorates' => collect(Household::accessibleGovernorates())->map(fn ($g) => [
                'value' => $g, 'label' => __('governorate.'.$g),
                'localities' => collect(config("aid.governorates.{$g}"))->map(fn ($l) => ['value' => $l, 'label' => __('locality.'.$l)])->values(),
            ])->values(),
        ];
    }
}
