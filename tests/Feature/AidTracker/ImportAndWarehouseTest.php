<?php

use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdImport;
use App\Modules\Inventory\Actions\StockLedger;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\UploadedFile;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->officer = $this->makeUser('field_officer', $this->foA);
});

function csvFile(array $rows): UploadedFile
{
    $lines = array_map(fn ($r) => implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $r)), $rows);

    return UploadedFile::fake()->createWithContent('families.csv', "\xEF\xBB\xBF".implode("\r\n", $lines));
}

it('checks every row with the form rules, holds back duplicates, and registers only after confirmation', function () {
    $existing = $this->makeHousehold($this->foA, ['national_id' => '400000001']);
    [$header, $example] = \App\Modules\Beneficiaries\Actions\ImportHouseholds::template();
    $row = fn (array $over) => array_values(array_replace(array_combine(array_keys(\App\Modules\Beneficiaries\Actions\ImportHouseholds::COLUMNS), $example), $over));

    $file = csvFile([
        $header,
        $row(['head_name' => 'Fictional One', 'national_id' => '400000010', 'phone' => '0599111111']),          // 2: valid (Arabic labels)
        $row(['head_name' => 'Fictional Two', 'size' => '3', 'females' => '1', 'males' => '1', 'phone' => '']), // 3: size mismatch
        $row(['head_name' => 'Fictional Three', 'national_id' => '400000001', 'phone' => '']),                 // 4: already registered
        $row(['head_name' => 'Fictional Four', 'national_id' => '400000010', 'phone' => '']),                  // 5: same ID as row 2
        $row(['head_name' => 'Fictional Five', 'displacement_status' => 'غير نازح', 'phone' => '']),           // 6: lives in Rafah: not allowed
        $row(['head_name' => 'Fictional Six', 'consent' => 'لا', 'phone' => '']),                              // 7: no consent
        $row(['head_name' => 'Fictional Seven', 'governorate' => 'Gaza', 'district' => 'Rimal', 'displacement_status' => 'resident',
            'current_governorate' => '', 'current_locality' => '', 'shelter_type' => '', 'phone' => '', 'national_id' => '']), // 8: valid (English labels)
    ]);

    $this->actingAs($this->officer)->post('/households/import', ['file' => $file, 'office_id' => $this->foA->id])->assertRedirect();
    $import = HouseholdImport::sole();
    expect($import->total)->toBe(7)->and($import->valid_count)->toBe(2)->and($import->error_count)->toBe(3)->and($import->duplicate_count)->toBe(2)
        ->and(collect($import->issues)->pluck('field', 'row')->all())->toMatchArray([3 => 'size', 4 => 'duplicate', 5 => 'duplicate_in_file', 6 => 'displacement_status', 7 => 'consent'])
        ->and(json_encode($import->issues))->not->toContain('Fictional')                 // issues hold no personal data
        ->and(Household::count())->toBe(1);                                               // nothing saved yet

    $this->post("/households/import/{$import->ulid}/confirm")->assertRedirect()->assertSessionHas('success');
    $import->refresh();
    expect($import->status)->toBe('imported')->and($import->imported_count)->toBe(2)->and($import->payload)->toBeNull()
        ->and(Household::where('office_id', $this->foA->id)->count())->toBe(3)
        ->and(Household::latest('id')->first()->current_governorate)->toBe('gaza');
    // Cannot be imported twice.
    $this->post("/households/import/{$import->ulid}/confirm")->assertSessionHas('error', __('errors.import_not_open'));
});

it('rejects a file without the expected header and keeps imports within the office', function () {
    $this->actingAs($this->officer)->post('/households/import', ['file' => csvFile([['a', 'b'], ['1', '2']]), 'office_id' => $this->foA->id])
        ->assertSessionHas('error', __('errors.import_bad_header'));
    $this->post('/households/import', ['file' => csvFile([['head_name', 'size']]), 'office_id' => $this->foB->id])->assertSessionHasErrors('office_id');

    $import = HouseholdImport::create(['office_id' => $this->foA->id, 'user_id' => $this->officer->id, 'filename' => 'x.csv']);
    $this->actingAs($this->makeUser('field_officer', $this->foB))->get("/households/import/{$import->ulid}")->assertNotFound();
    $this->actingAs($this->makeUser('viewer', $this->co))->get('/households/import')->assertForbidden();
    $this->travel(25)->hours();
    $this->actingAs($this->officer)->post("/households/import/{$import->ulid}/confirm")->assertSessionHas('error', __('errors.import_not_open'));
});

it('opens warehouses and closes them only when empty', function () {
    $pm = $this->makeUser('project_manager', $this->co);
    $this->actingAs($pm)->post('/inventory/warehouses', ['code' => 'WH-NEW', 'name' => 'New', 'office_id' => $this->foA->id, 'governorate' => 'rafah', 'locality' => 'rafah_city'])
        ->assertSessionHasErrors('governorate');
    $this->post('/inventory/warehouses', ['code' => 'WH-NEW', 'name' => 'New', 'office_id' => $this->foA->id, 'governorate' => 'middle_area', 'locality' => 'nuseirat'])->assertRedirect();
    $warehouse = Warehouse::where('code', 'WH-NEW')->sole();

    $item = InventoryItem::create(['code' => 'FP', 'modality' => 'food_parcel', 'name_en' => 'Parcel', 'name_ar' => 'طرد', 'unit' => 'parcel']);
    app(StockLedger::class)->receive($warehouse, $item, 5, $pm);
    $close = ['code' => 'WH-NEW', 'name' => 'New', 'office_id' => $this->foA->id, 'governorate' => 'middle_area', 'locality' => 'nuseirat', 'is_active' => false];
    $this->put("/inventory/{$warehouse->ulid}", $close)->assertSessionHas('error', __('errors.warehouse_not_empty'));
    app(StockLedger::class)->writeOff($warehouse, $item, 'adjustment', -5, 'Moved to WH-A', $pm);
    $this->put("/inventory/{$warehouse->ulid}", $close)->assertRedirect();
    expect($warehouse->fresh()->is_active)->toBeFalse();
    expect(fn () => app(StockLedger::class)->receive($warehouse->fresh(), $item, 1, $pm))->toThrow(\App\Modules\Core\Exceptions\BusinessRuleException::class);

    // Keepers run a warehouse but do not open or close them.
    $this->actingAs($this->makeUser('warehouse_keeper', $this->foA))->get('/inventory/warehouses/create')->assertForbidden();
});
