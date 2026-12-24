<?php

use App\Modules\Distributions\Models\Distribution;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Reporting\Queries\DashboardKpis;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->project = $this->activeProject($this->co);
    $this->eligible = collect(range(1, 3))->map(fn () => tap($this->makeHousehold($this->foA), fn ($h) => $this->makeEligible($this->project, $h)));
    $this->notEligible = $this->makeHousehold($this->foA); // registered but never enrolled
    $this->pm = $this->makeUser('project_manager', $this->co);
    $this->officer = $this->makeUser('field_officer', $this->foA);
});

function cashDistribution($test): string
{
    Sanctum::actingAs($test->pm, ['distributions:read', 'distributions:write']);

    return $test->postJson('/api/v1/distributions', [
        'project_id' => $test->project->ulid, 'title' => 'Cash round 1', 'modality' => 'cash',
        'planned_date' => now()->toDateString(), 'location' => 'Mafraq site', 'cash_amount' => 750,
        'codes_expire_at' => now()->addWeek()->toDateString(),
    ])->assertCreated()->json('data.id');
}

it('runs a cash distribution end to end with redemption codes', function () {
    $id = cashDistribution($this);

    // List = eligible households only, each with a unique code.
    $this->postJson("/api/v1/distributions/{$id}/generate-list")->assertOk()->assertJsonPath('recipients', 3);
    $recipients = DistributionRecipient::all();
    expect($recipients->pluck('household_id')->sort()->values()->all())->toBe($this->eligible->pluck('id')->sort()->values()->all())
        ->and($recipients->pluck('redemption_code')->unique())->toHaveCount(3)
        ->and($recipients->pluck('amount')->unique()->all())->toBe(['750.00']);

    // Codes cannot be redeemed before the distribution starts.
    Sanctum::actingAs($this->officer, ['distributions:write']);
    $code = DistributionRecipient::formatCode($recipients[0]->redemption_code);
    $this->postJson("/api/v1/distributions/{$id}/redeem", ['code' => $code])->assertStatus(409)->assertJsonPath('code', 'distribution_not_in_progress');

    Sanctum::actingAs($this->pm, ['distributions:write']);
    $this->postJson("/api/v1/distributions/{$id}/start")->assertOk()->assertJsonPath('data.status', 'in_progress');

    Sanctum::actingAs($this->officer, ['distributions:write']);
    $this->postJson("/api/v1/distributions/{$id}/redeem", ['code' => strtolower($code)])->assertOk()
        ->assertJsonPath('data.status', 'received')->assertJsonPath('data.amount', '750.00');
    $this->postJson("/api/v1/distributions/{$id}/redeem", ['code' => $code])->assertStatus(409)->assertJsonPath('code', 'receipt_already_recorded');
    $this->postJson("/api/v1/distributions/{$id}/redeem", ['code' => 'AAAA-BBBB'])->assertStatus(409)->assertJsonPath('code', 'invalid_code');

    // Closing marks the others absent and locks the list.
    Sanctum::actingAs($this->pm, ['distributions:read', 'distributions:write']);
    $this->postJson("/api/v1/distributions/{$id}/close")->assertOk();
    $this->getJson("/api/v1/distributions/{$id}")->assertJsonPath('data.stats', ['recipients' => 3, 'received' => 1, 'absent' => 2]);
    $this->postJson("/api/v1/distributions/{$id}/generate-list")->assertStatus(409)->assertJsonPath('code', 'distribution_locked');

    // Dashboard KPIs come from the same records.
    $kpi = DashboardKpis::for($this->pm)->summary();
    expect($kpi['cash'][0])->toBe(['currency' => 'ILS', 'amount' => 750.0])
        ->and($kpi['households_assisted'])->toBe(1)
        ->and($kpi['delivery_rate'])->toBe(33.3);
});

it('rejects expired codes', function () {
    $id = cashDistribution($this);
    $this->postJson("/api/v1/distributions/{$id}/generate-list");
    $this->postJson("/api/v1/distributions/{$id}/start");
    Distribution::where('ulid', $id)->update(['codes_expire_at' => now()->subDay()]);

    Sanctum::actingAs($this->officer, ['distributions:write']);
    $code = DistributionRecipient::first()->redemption_code;
    $this->postJson("/api/v1/distributions/{$id}/redeem", ['code' => $code])->assertStatus(409)->assertJsonPath('code', 'code_expired');
});

it('records in-kind receipts once, even when submitted twice', function () {
    $this->actingAs($this->pm)->post("/projects/{$this->project->ulid}/distributions", [
        'title' => 'Food round 1', 'modality' => 'food_parcel', 'planned_date' => now()->toDateString(), 'location' => 'Site', 'items_per_household' => 2,
    ])->assertRedirect();
    $distribution = Distribution::first();
    $this->post("/distributions/{$distribution->ulid}/generate-list");
    $this->post("/distributions/{$distribution->ulid}/start");
    $recipient = $distribution->recipients()->first();

    $this->actingAs($this->officer)->post("/distributions/{$distribution->ulid}/recipients/{$recipient->ulid}/receipt")->assertSessionHas('success');
    $this->post("/distributions/{$distribution->ulid}/recipients/{$recipient->ulid}/receipt")->assertSessionHas('error');

    expect($distribution->recipients()->where('status', 'received')->count())->toBe(1)
        ->and(DashboardKpis::for($this->pm)->summary()['food_parcels'])->toBe(2);
});

it('does not allow distributions outside the project period or on inactive projects', function () {
    Sanctum::actingAs($this->pm, ['distributions:write']);
    $payload = ['project_id' => $this->project->ulid, 'title' => 'Kits', 'modality' => 'hygiene_kit', 'location' => 'Site', 'items_per_household' => 1];

    $this->postJson('/api/v1/distributions', $payload + ['planned_date' => now()->addYears(3)->toDateString()])
        ->assertStatus(409)->assertJsonPath('code', 'date_outside_project');
    $this->project->update(['status' => 'closing']);
    $this->postJson('/api/v1/distributions', $payload + ['planned_date' => now()->toDateString()])
        ->assertStatus(409)->assertJsonPath('code', 'project_not_active');
});

it('does not let a field officer manage distributions', function () {
    Sanctum::actingAs($this->officer, ['distributions:read', 'distributions:write']);
    $this->postJson('/api/v1/distributions', ['project_id' => $this->project->ulid])->assertForbidden();
});
