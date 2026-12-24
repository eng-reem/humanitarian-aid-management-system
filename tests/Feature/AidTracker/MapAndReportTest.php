<?php

use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Reporting\Queries\MapData;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->project = $this->activeProject($this->co);
    $this->pm = $this->makeUser('project_manager', $this->co);
});

it('maps households by current or origin locality and hides small counts', function () {
    $displaced = ['displacement_status' => 'displaced', 'current_governorate' => 'khan_younis', 'current_locality' => 'al_mawasi', 'shelter_type' => 'tent_camp'];
    foreach (range(1, 4) as $i) {
        $this->makeHousehold($this->foA, $displaced);
    }
    $this->makeHousehold($this->foA, ['displacement_status' => 'displaced', 'current_governorate' => 'middle_area', 'current_locality' => 'nuseirat', 'shelter_type' => 'rented']);

    $current = collect(MapData::for($this->pm, 'current'))->keyBy('locality');
    expect($current['al_mawasi']['households'])->toBe(4)->and($current['al_mawasi']['tents'])->toBe(4)
        ->and($current['nuseirat']['suppressed'])->toBeTrue()->and($current['nuseirat']['households'])->toBeNull();

    $origin = collect(MapData::for($this->pm, 'origin'));
    expect($origin->pluck('locality'))->not->toContain('al_mawasi');

    $this->actingAs($this->pm)->get('/map?by=origin')->assertOk()->assertInertia(fn ($page) => $page->component('Map/Index')->where('by', 'origin'));
    // Another field office only sees its own households.
    expect(MapData::for($this->makeUser('field_officer', $this->foB)))->toBe([]);
});

it('builds a disaggregated project report without personal data', function () {
    $woman = $this->makeHousehold($this->foA, ['head_gender' => 'f', 'size' => 5, 'females' => 3, 'males' => 2, 'children_under_5' => 2, 'head_name' => 'Secret Fictional Name']);
    $other = $this->makeHousehold($this->foA, ['head_gender' => 'm', 'size' => 3, 'females' => 1, 'males' => 2, 'children_under_5' => 0]);
    $this->makeEligible($this->project, $woman);
    $this->makeEligible($this->project, $other);

    Sanctum::actingAs($this->pm, ['distributions:read', 'distributions:write']);
    $id = $this->postJson('/api/v1/distributions', ['project_id' => $this->project->ulid, 'title' => 'R1', 'modality' => 'food_parcel', 'planned_date' => now()->toDateString(), 'location' => 'Point', 'items_per_household' => 2])->json('data.id');
    $this->postJson("/api/v1/distributions/{$id}/generate-list");
    DistributionRecipient::where('household_id', $woman->id)->update(['status' => 'received', 'received_at' => now()]);

    $response = $this->actingAs($this->pm)->get("/projects/{$this->project->ulid}/report?from=".now()->subMonth()->toDateString().'&to='.now()->toDateString())->assertOk();
    $report = $response->viewData('page')['props']['report'];
    expect($report['reach']['households'])->toBe(1)->and($report['reach']['individuals'])->toBe(5)
        ->and($report['reach']['female_headed'])->toBe(1)->and($report['reach']['children_under_5'])->toBe(2)
        ->and($report['by_modality'][0]['items'])->toBe(2)
        ->and($report['distributions'][0]['listed'])->toBe(2)->and($report['distributions'][0]['rate'])->toBe(50)
        ->and(json_encode($response->viewData('page')))->not->toContain('Secret Fictional Name');

    $this->get("/projects/{$this->project->ulid}/report?from=2027-02-01&to=2027-01-01")->assertSessionHasErrors('to');
    $this->actingAs($this->makeUser('field_officer', $this->foA))->get("/projects/{$this->project->ulid}/report")->assertOk();
});
