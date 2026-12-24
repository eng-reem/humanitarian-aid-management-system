<?php

use App\Modules\Programmes\Models\Project;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(fn () => $this->setUpOrganisation());

it('hides households of another field office on the web and in the API (404, not 403)', function () {
    $mine = $this->makeHousehold($this->foA);
    $other = $this->makeHousehold($this->foB);
    $officer = $this->makeUser('field_officer', $this->foA);

    $this->actingAs($officer)->get("/households/{$other->ulid}")->assertNotFound();
    $this->actingAs($officer)->get("/households/{$mine->ulid}")->assertOk();

    Sanctum::actingAs($officer, ['beneficiaries:read']);
    $this->getJson("/api/v1/households/{$other->ulid}")->assertNotFound();
    $this->getJson('/api/v1/households')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->ulid);
});

it('lets a country office user see every field office below it', function () {
    $this->makeHousehold($this->foA);
    $this->makeHousehold($this->foB);
    Sanctum::actingAs($this->makeUser('project_manager', $this->co), ['beneficiaries:read']);

    $this->getJson('/api/v1/households')->assertOk()->assertJsonCount(2, 'data');
});

it('never gives a token more than its abilities', function () {
    $pm = $this->makeUser('project_manager', $this->co);
    Sanctum::actingAs($pm, ['projects:read']);

    $this->getJson('/api/v1/projects')->assertOk();
    $this->postJson('/api/v1/projects', [])->assertForbidden();
});

it('issues tokens only for valid credentials and returns 401 without one', function () {
    $user = $this->makeUser('viewer', $this->hq);

    $this->getJson('/api/v1/me')->assertUnauthorized();
    $this->postJson('/api/v1/auth/tokens', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'test'])->assertUnprocessable();
    $token = $this->postJson('/api/v1/auth/tokens', ['email' => $user->email, 'password' => 'password', 'device_name' => 'postman', 'abilities' => ['projects:read']])
        ->assertCreated()->json('token');

    $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.token_abilities', ['projects:read']);
});

it('returns the same projects through the web page and the API (parity)', function () {
    $this->activeProject($this->co);
    $this->activeProject($this->foA);
    $pm = $this->makeUser('project_manager', $this->co);

    $webIds = collect($this->actingAs($pm)->get('/projects')->viewData('page')['props']['projects']['data'])->pluck('id')->sort()->values();
    Sanctum::actingAs($pm, ['projects:read']);
    $apiIds = collect($this->getJson('/api/v1/projects')->json('data'))->pluck('id')->sort()->values();

    expect($webIds->all())->toBe($apiIds->all())->and($webIds)->toHaveCount(2);
});

it('creates a project through the API with a generated code and enforces the lifecycle', function () {
    $pm = $this->makeUser('project_manager', $this->co);
    Sanctum::actingAs($pm, ['projects:read', 'projects:write']);

    $id = $this->postJson('/api/v1/projects', [
        'name' => 'API project', 'office_id' => $this->co->id, 'sector' => 'cash', 'donor_name' => 'Fictional',
        'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'budget' => 0,
    ])->assertCreated()->assertHeader('Location')->assertJsonPath('data.code', 'GRI-GZ-2026-001')->assertJsonPath('data.budget.currency', 'ILS')->json('data.id');

    // A project manager cannot approve (that is the director's permission).
    $this->postJson("/api/v1/projects/{$id}/approve")->assertForbidden();

    $director = $this->makeUser('country_director', $this->co);
    Sanctum::actingAs($director, ['projects:read', 'projects:write']);
    $this->postJson("/api/v1/projects/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("/api/v1/projects/{$id}/activate")->assertStatus(409)->assertJsonPath('code', 'project_activation_requirements_not_met');
    $this->postJson("/api/v1/projects/{$id}/close")->assertStatus(409)->assertJsonPath('code', 'invalid_state_transition');

    Project::where('ulid', $id)->update(['budget' => 5000]);
    // A budget is not enough: at least one grant must fund the project (FR-PRG-7).
    $this->postJson("/api/v1/projects/{$id}/activate")->assertStatus(409)->assertJsonPath('code', 'project_activation_requirements_not_met');
    $this->fundProject(Project::where('ulid', $id)->first(), 5000);
    $this->postJson("/api/v1/projects/{$id}/activate")->assertOk()->assertJsonPath('data.status', 'active');
});

it('validates input with 422 and rejects unknown sort fields with 400', function () {
    Sanctum::actingAs($this->makeUser('project_manager', $this->co), ['projects:read', 'projects:write']);

    $this->postJson('/api/v1/projects', ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name', 'sector', 'end_date']);
    $this->getJson('/api/v1/projects?sort=password')->assertStatus(400);
});
