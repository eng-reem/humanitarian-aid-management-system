<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->project = $this->activeProject($this->co);
    $this->pm = $this->makeUser('project_manager', $this->co);
    $this->keeper = $this->makeUser('warehouse_keeper', $this->foA);
    $this->parcel = InventoryItem::create(['code' => 'FP', 'modality' => 'food_parcel', 'name_en' => 'Food parcel', 'name_ar' => 'طرد', 'unit' => 'parcel', 'low_stock_threshold' => 10]);
    $this->warehouse = Warehouse::create(['code' => 'WH-A', 'office_id' => $this->foA->id, 'name' => 'Warehouse A', 'governorate' => 'north_gaza', 'locality' => 'jabalia']);
    $this->households = collect(range(1, 3))->map(fn () => tap($this->makeHousehold($this->foA), fn ($h) => $this->makeEligible($this->project, $h)));
});

function foodRound($test): string
{
    Sanctum::actingAs($test->pm, ['distributions:read', 'distributions:write']);
    $id = $test->postJson('/api/v1/distributions', ['project_id' => $test->project->ulid, 'title' => 'R', 'modality' => 'food_parcel',
        'planned_date' => now()->toDateString(), 'location' => 'Point', 'items_per_household' => 2])->json('data.id');
    $test->postJson("/api/v1/distributions/{$id}/generate-list")->assertOk();

    return $id;
}

it('receives goods, never lets the balance go below zero, and keeps the ledger append-only', function () {
    $this->actingAs($this->keeper)->post("/inventory/{$this->warehouse->ulid}/receipts", ['item' => 'FP', 'quantity' => 20, 'reference' => 'GRN-1', 'source' => 'Fictional donor'])
        ->assertSessionHas('success');
    $this->post("/inventory/{$this->warehouse->ulid}/write-offs", ['item' => 'FP', 'type' => 'loss', 'quantity' => 25, 'note' => 'Flood'])
        ->assertSessionHas('error', __('errors.stock_insufficient'));
    $this->post("/inventory/{$this->warehouse->ulid}/write-offs", ['item' => 'FP', 'type' => 'loss', 'quantity' => 3, 'note' => 'Damaged'])->assertSessionHas('success');
    expect($this->warehouse->balanceOf($this->parcel->id))->toBe(17)
        ->and(AuditLog::where('action', 'stock.loss')->count())->toBe(1);

    expect(fn () => StockMovement::first()->update(['quantity' => 999]))->toThrow(LogicException::class);

    // Another field office's keeper cannot see or use this warehouse; a field officer can only look.
    $this->actingAs($this->makeUser('warehouse_keeper', $this->foB))->get("/inventory/{$this->warehouse->ulid}")->assertNotFound();
    $officer = $this->makeUser('field_officer', $this->foA);
    $this->actingAs($officer)->get("/inventory/{$this->warehouse->ulid}")->assertOk();
    $this->actingAs($officer)->post("/inventory/{$this->warehouse->ulid}/receipts", ['item' => 'FP', 'quantity' => 1, 'reference' => 'x', 'source' => 'y'])->assertForbidden();
});

it('sends what the list needs, blocks receipts beyond it, and returns leftovers at closing', function () {
    $id = foodRound($this);
    $this->actingAs($this->keeper)->post("/inventory/{$this->warehouse->ulid}/receipts", ['item' => 'FP', 'quantity' => 5, 'reference' => 'GRN-1', 'source' => 'Donor']);

    // 3 households × 2 parcels = 6 needed, only 5 in stock.
    $this->post("/distributions/{$id}/dispatch", ['warehouse' => $this->warehouse->ulid])->assertSessionHas('error', __('errors.stock_insufficient'));
    $this->post("/distributions/{$id}/dispatch", ['warehouse' => $this->warehouse->ulid, 'quantity' => 4])->assertSessionHas('success');

    $this->actingAs($this->pm)->post("/distributions/{$id}/start");
    $recipients = DistributionRecipient::orderBy('id')->get();
    $officer = $this->makeUser('field_officer', $this->foA);
    $this->actingAs($officer)->post("/distributions/{$id}/recipients/{$recipients[0]->ulid}/receipt")->assertSessionHas('success');
    $this->post("/distributions/{$id}/recipients/{$recipients[1]->ulid}/receipt")->assertSessionHas('success');
    // 4 parcels sent, 4 handed out: the third household must wait for more stock.
    $this->post("/distributions/{$id}/recipients/{$recipients[2]->ulid}/receipt")->assertSessionHas('error', __('errors.stock_exhausted'));

    // Top up with the last parcel, then close without the third household collecting it.
    $this->actingAs($this->keeper)->post("/distributions/{$id}/dispatch", ['warehouse' => $this->warehouse->ulid, 'quantity' => 1])->assertSessionHas('success');
    expect($this->warehouse->balanceOf($this->parcel->id))->toBe(0);
    $this->actingAs($this->pm)->post("/distributions/{$id}/close")->assertSessionHas('success');

    // The third household was absent: its parcel (1 sent, not handed out) goes back to the shelf.
    $return = StockMovement::where('type', 'return')->sole();
    expect($return->quantity)->toBe(1)->and($this->warehouse->balanceOf($this->parcel->id))->toBe(1);

    // Cash rounds do not use stock; a second warehouse cannot supply the same round.
    $other = Warehouse::create(['code' => 'WH-B', 'office_id' => $this->foA->id, 'name' => 'B', 'governorate' => 'north_gaza', 'locality' => 'jabalia']);
    $id2 = foodRound($this);
    $this->actingAs($this->keeper)->post("/distributions/{$id2}/dispatch", ['warehouse' => $this->warehouse->ulid, 'quantity' => 1]);
    $this->post("/distributions/{$id2}/dispatch", ['warehouse' => $other->ulid, 'quantity' => 1])->assertSessionHas('error', __('errors.stock_other_warehouse'));
});

it('alerts the keeper when an item falls below its minimum', function () {
    app(\App\Modules\Inventory\Actions\StockLedger::class)->receive($this->warehouse, $this->parcel, 4, $this->keeper);
    $this->artisan('aid:daily-alerts')->assertSuccessful();
    $alert = $this->keeper->notifications()->sole();
    expect($alert->data['type'])->toBe('stock_low')->and($alert->data['params']['balance'])->toBe(4);
    $this->actingAs($this->keeper)->get('/inventory')->assertOk()->assertInertia(fn ($page) => $page->where('warehouses.0.balances.FP', 4));
});
