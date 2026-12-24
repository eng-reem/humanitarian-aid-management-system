<?php

use App\Modules\Distributions\Models\Distribution;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->project = $this->activeProject($this->co);
    $this->pm = $this->makeUser('project_manager', $this->co);
    $this->mawasi = $this->makeHousehold($this->foA, ['governorate' => 'khan_younis', 'district' => 'al_mawasi']);
    $this->city = $this->makeHousehold($this->foA, ['governorate' => 'khan_younis', 'district' => 'khan_younis_city']);
    $this->north = $this->makeHousehold($this->foA, ['governorate' => 'north_gaza', 'district' => 'jabalia']);
    foreach ([$this->mawasi, $this->city, $this->north] as $h) {
        $this->makeEligible($this->project, $h);
    }
});

function areaRound(array $area): array
{
    return ['title' => 'R', 'modality' => 'food_parcel', 'planned_date' => now()->addDays(3)->toDateString(), 'location' => 'Point', 'items_per_household' => 1] + $area;
}

it('lists only households living in the area the distribution serves', function () {
    $this->actingAs($this->pm)->post("/projects/{$this->project->ulid}/distributions", areaRound(['target_governorate' => 'khan_younis', 'target_localities' => ['al_mawasi']]))
        ->assertSessionHasNoErrors();
    $distribution = Distribution::sole();
    expect($distribution->targetAreaLabel())->toContain(__('locality.al_mawasi'));

    $this->post("/distributions/{$distribution->ulid}/generate-list");
    expect($distribution->recipients()->pluck('household_id')->all())->toBe([$this->mawasi->id]);

    // Moving away afterwards is flagged on the distribution page.
    $this->mawasi->update(['displacement_status' => 'displaced', 'current_governorate' => 'middle_area', 'current_locality' => 'nuseirat']);
    $this->get("/distributions/{$distribution->ulid}")->assertInertia(fn ($p) => $p->where('movedAway', 1));
});

it('rejects areas people cannot live in and localities outside the governorate', function () {
    $this->actingAs($this->pm);
    $this->post("/projects/{$this->project->ulid}/distributions", areaRound(['target_governorate' => 'rafah']))->assertSessionHasErrors('target_governorate');
    $this->post("/projects/{$this->project->ulid}/distributions", areaRound(['target_governorate' => 'khan_younis', 'target_localities' => ['jabalia']]))
        ->assertSessionHasErrors('target_localities.0');
    $this->post("/projects/{$this->project->ulid}/distributions", areaRound(['target_governorate' => 'north_gaza']))->assertSessionHasNoErrors();
    $this->post('/distributions/'.Distribution::sole()->ulid.'/generate-list');
    expect(Distribution::sole()->recipients()->pluck('household_id')->all())->toBe([$this->north->id]);
});

it('keeps project-wide lists when no area is set', function () {
    $this->actingAs($this->pm)->post("/projects/{$this->project->ulid}/distributions", areaRound([]));
    $this->post('/distributions/'.Distribution::sole()->ulid.'/generate-list');
    expect(Distribution::sole()->recipients()->count())->toBe(3);
});
