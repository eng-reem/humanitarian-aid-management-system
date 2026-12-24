<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Distributions\Models\DistributionRecipient;
use App\Modules\Programmes\Queries\ProjectIndicators;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    // Half of the project's time has passed.
    $this->project = $this->activeProject($this->co, ['start_date' => now()->subDays(100), 'end_date' => now()->addDays(100)]);
    $this->pm = $this->makeUser('project_manager', $this->co);
    foreach (range(1, 4) as $i) {
        $this->makeEligible($this->project, $this->makeHousehold($this->foA, ['size' => 5, 'head_gender' => $i <= 1 ? 'f' : 'm']));
    }
    Sanctum::actingAs($this->pm, ['distributions:read', 'distributions:write']);
    $id = $this->postJson('/api/v1/distributions', ['project_id' => $this->project->ulid, 'title' => 'R', 'modality' => 'food_parcel',
        'planned_date' => now()->toDateString(), 'location' => 'Point', 'items_per_household' => 2])->json('data.id');
    $this->postJson("/api/v1/distributions/{$id}/generate-list");
    DistributionRecipient::orderBy('id')->limit(3)->update(['status' => 'received', 'received_at' => now()]);
    $this->pm = $this->pm->fresh(); // drop the API token's limited abilities for the web requests
});

it('measures progress against targets and compares it with the time passed', function () {
    $this->actingAs($this->pm)->post("/projects/{$this->project->ulid}/targets", ['targets' => [
        'households_reached' => 4, 'individuals_reached' => 100, 'food_parcels_delivered' => 6, 'female_headed_reached' => 1,
        'received_full_rate' => 90, 'cash_disbursed' => null, 'made_up' => 5,
    ]])->assertSessionHasNoErrors()->assertSessionMissing('error');
    expect($this->project->targets()->count())->toBe(5);

    $r = collect(ProjectIndicators::for($this->project->fresh()))->keyBy('indicator');
    expect($r['households_reached'])->toMatchArray(['actual' => 3, 'progress' => 75.0, 'status' => 'on_track'])
        ->and($r['individuals_reached'])->toMatchArray(['actual' => 15, 'status' => 'behind'])        // 15% at half time
        ->and($r['food_parcels_delivered'])->toMatchArray(['actual' => 6, 'status' => 'achieved'])
        ->and($r['received_full_rate']['status'])->toBe('no_data');                                // no follow-up calls yet

    // Shown on the project page and in the donor report; the change is audited.
    $this->get("/projects/{$this->project->ulid}")->assertInertia(fn ($p) => $p->has('targets.items', 5)->where('targets.editable', true));
    expect($this->get("/projects/{$this->project->ulid}/report")->viewData('page')['props']['report']['targets'])->toHaveCount(5)
        ->and(AuditLog::where('action', 'project.targets_updated')->sole()->properties['after']['households_reached'])->toEqual(4);

    // An empty value removes the target.
    $this->post("/projects/{$this->project->ulid}/targets", ['targets' => ['individuals_reached' => null]]);
    expect($this->project->targets()->pluck('indicator'))->not->toContain('individuals_reached');
});

it('only lets project editors set targets, and keeps percentages at 100 or less', function () {
    $this->actingAs($this->pm)->post("/projects/{$this->project->ulid}/targets", ['targets' => ['satisfied_rate' => 120]])
        ->assertSessionHasErrors('targets.satisfied_rate');
    $this->actingAs($this->makeUser('field_officer', $this->foA))->post("/projects/{$this->project->ulid}/targets", ['targets' => ['households_reached' => 9]])
        ->assertForbidden();
    $this->project->update(['status' => 'closed']);
    $this->actingAs($this->pm)->post("/projects/{$this->project->ulid}/targets", ['targets' => ['households_reached' => 9]])
        ->assertForbidden();                                             // closed projects cannot be edited at all
});
