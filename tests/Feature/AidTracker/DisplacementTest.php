<?php

use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Reporting\Queries\DashboardKpis;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(fn () => $this->setUpOrganisation());

function displacedFromRafah(array $overrides = []): array
{
    return array_merge([
        'governorate' => 'rafah', 'district' => 'tal_al_sultan',
        'displacement_status' => 'displaced', 'current_governorate' => 'khan_younis', 'current_locality' => 'al_mawasi',
        'shelter_type' => 'tent_camp', 'shelter_name' => 'Fictional camp 7', 'displaced_since' => now()->subYear()->toDateString(),
    ], $overrides);
}

it('records origin and current location for a displaced household', function () {
    Sanctum::actingAs($this->makeUser('field_officer', $this->foA), ['beneficiaries:read', 'beneficiaries:write']);

    $this->postJson('/api/v1/households', $this->householdData($this->foA, displacedFromRafah()))
        ->assertCreated()
        ->assertJsonPath('data.governorate', 'rafah')
        ->assertJsonPath('data.current_governorate', 'khan_younis')
        ->assertJsonPath('data.current_locality', 'al_mawasi')
        ->assertJsonPath('data.shelter_type', 'tent_camp');
});

it('does not accept an inaccessible governorate as current location', function () {
    Sanctum::actingAs($this->makeUser('field_officer', $this->foA), ['beneficiaries:write']);

    // Displaced to Rafah: not possible.
    $this->postJson('/api/v1/households', $this->householdData($this->foA, displacedFromRafah(['current_governorate' => 'rafah', 'current_locality' => 'rafah_city'])))
        ->assertJsonValidationErrors('current_governorate');
    // From Rafah but "not displaced": would mean living in Rafah.
    $this->postJson('/api/v1/households', $this->householdData($this->foA, ['governorate' => 'rafah', 'district' => 'shaboura', 'displacement_status' => 'resident']))
        ->assertJsonValidationErrors('displacement_status');
    // Displaced needs a current location and a shelter type, and the locality must be in that governorate.
    $this->postJson('/api/v1/households', $this->householdData($this->foA, ['displacement_status' => 'displaced']))
        ->assertJsonValidationErrors(['current_governorate', 'current_locality', 'shelter_type']);
    $this->postJson('/api/v1/households', $this->householdData($this->foA, displacedFromRafah(['current_locality' => 'jabalia'])))
        ->assertJsonValidationErrors('current_locality');
});

it('treats Deir al-Balah as a locality of the Middle Area, not a governorate', function () {
    Sanctum::actingAs($this->makeUser('field_officer', $this->foA), ['beneficiaries:write']);

    $this->postJson('/api/v1/households', $this->householdData($this->foA, ['governorate' => 'deir_al_balah', 'district' => 'nuseirat']))
        ->assertJsonValidationErrors('governorate');
    $this->postJson('/api/v1/households', $this->householdData($this->foA, ['governorate' => 'middle_area', 'district' => 'nuseirat']))
        ->assertCreated();
});

it('keeps a non-displaced household at its place of origin', function () {
    $household = $this->makeHousehold($this->foA, ['governorate' => 'gaza', 'district' => 'rimal']);

    expect($household->fresh())
        ->current_governorate->toBe('gaza')
        ->current_locality->toBe('rimal')
        ->shelter_type->toBe('own_home');

    // Becoming displaced raises the vulnerability score.
    $before = $household->vulnerability_score;
    Sanctum::actingAs($this->makeUser('field_officer', $this->foA), ['beneficiaries:write']);
    $this->putJson("/api/v1/households/{$household->ulid}", [
        'displacement_status' => 'displaced', 'current_governorate' => 'middle_area', 'current_locality' => 'nuseirat_camp', 'shelter_type' => 'collective_centre',
    ])->assertOk()->assertJsonPath('data.current_governorate', 'middle_area');
    expect($household->fresh()->vulnerability_score)->toBe($before + 15);
});

it('targets a distribution list at households currently living in one governorate', function () {
    $project = $this->activeProject($this->co);
    $inMawasi = $this->makeHousehold($this->foA, displacedFromRafah());
    $inGaza = $this->makeHousehold($this->foA, ['governorate' => 'gaza', 'district' => 'rimal']);
    $this->makeEligible($project, $inMawasi);
    $this->makeEligible($project, $inGaza);

    Sanctum::actingAs($this->makeUser('project_manager', $this->co), ['distributions:read', 'distributions:write']);
    $id = $this->postJson('/api/v1/distributions', [
        'project_id' => $project->ulid, 'title' => 'Food round', 'modality' => 'food_parcel',
        'planned_date' => now()->toDateString(), 'location' => 'Al-Mawasi point', 'items_per_household' => 1,
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/distributions/{$id}/generate-list", ['governorate' => 'khan_younis'])->assertOk()->assertJsonPath('recipients', 1);
    expect(DistributionRecipient::pluck('household_id')->all())->toBe([$inMawasi->id]);
    $this->postJson("/api/v1/distributions/{$id}/generate-list", ['governorate' => 'nowhere'])->assertJsonValidationErrors('governorate');

    // Dashboard counts by current location, and shows where people came from.
    $kpis = DashboardKpis::for($this->makeUser('country_director', $this->co));
    $byGov = collect($kpis->byGovernorate())->keyBy('governorate');
    expect($kpis->summary()['displaced_households'])->toBe(1)
        ->and($byGov['rafah']['households'])->toBe(0)
        ->and($byGov['rafah']['origin_households'])->toBe(1)
        ->and($byGov['khan_younis']['households'])->toBe(1);
});
