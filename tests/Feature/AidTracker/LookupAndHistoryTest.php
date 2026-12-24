<?php

use App\Modules\Core\Models\AuditLog;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->project = $this->activeProject($this->co);
    $this->pm = $this->makeUser('project_manager', $this->co);
    $this->officer = $this->makeUser('field_officer', $this->foA);
    $this->household = $this->makeHousehold($this->foA, ['phone' => '0599123456', 'national_id' => '412345678']);
    $this->makeEligible($this->project, $this->household);
    Sanctum::actingAs($this->pm, ['distributions:read', 'distributions:write']);
    $id = $this->postJson('/api/v1/distributions', ['project_id' => $this->project->ulid, 'title' => 'R', 'modality' => 'food_parcel',
        'planned_date' => now()->addDays(3)->toDateString(), 'location' => 'Point A', 'items_per_household' => 1])->json('data.id');
    $this->postJson("/api/v1/distributions/{$id}/generate-list");
});

it('finds a household by phone, ID number or reference without keeping the searched value', function () {
    $this->actingAs($this->officer);
    foreach (['+970 599 123 456', '412345678', strtolower($this->household->reference)] as $q) {
        $r = $this->postJson('/lookup', ['q' => $q])->assertOk()->json('results');
        expect($r)->toHaveCount(1)->and($r[0]['reference'])->toBe($this->household->reference)
            ->and($r[0]['upcoming'][0]['location'])->toBe('Point A')
            ->and($r[0]['enrolments'][0]['status'])->toBe('eligible');
    }
    expect($this->postJson('/lookup', ['q' => '0599000000'])->json('results'))->toBe([]);
    $logs = AuditLog::where('action', 'household.lookup')->get();
    expect($logs)->toHaveCount(4)->and(json_encode($logs->pluck('properties')))->not->toContain('599123456')->not->toContain('412345678');
});

it('only tells other offices where the household is registered', function () {
    $this->actingAs($this->makeUser('field_officer', $this->foB));
    $res = $this->postJson('/lookup', ['q' => '0599123456'])->assertOk();
    expect($res->json('results'))->toBe([])->and($res->json('elsewhere'))->toBe([$this->foA->name]);
    $this->actingAs($this->makeUser('warehouse_keeper', $this->foA))->postJson('/lookup', ['q' => '0599123456'])->assertForbidden();
});

it('shows the household history without complaints the viewer may not see', function () {
    $this->actingAs($this->officer)->post('/feedback', ['channel' => 'hotline', 'category' => 'fraud', 'description' => 'Fictional report',
        'household_reference' => $this->household->reference, 'consent_given' => true])->assertSessionHasNoErrors();
    expect(\App\Modules\Feedback\Models\FeedbackCase::sole()->household_id)->toBe($this->household->id);
    $history = fn () => collect($this->get("/households/{$this->household->ulid}")->viewData('page')['props']['history'])->pluck('type');
    expect($history())->toContain('registered', 'enrolment_requested', 'enrolment_verified', 'enrolment_eligible', 'listed')
        ->not->toContain('feedback');                                    // fraud cases are restricted
    $focal = $this->makeUser('cfm_focal_point_restricted', $this->co);
    $focal->givePermissionTo('beneficiaries.view');                      // focal point who may also open household files
    $this->actingAs($focal);
    expect($history())->toContain('feedback');
});
