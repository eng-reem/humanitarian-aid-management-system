<?php

use App\Modules\Core\Notifications\StaffAlert;
use App\Modules\Programmes\Models\Donor;
use App\Modules\Programmes\Models\Grant;
use App\Modules\Programmes\Models\GrantReport;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->go = $this->makeUser('grants_officer', $this->hq);
    $this->donor = Donor::create(['name' => 'Fictional Relief Fund', 'type' => 'foundation']);
});

function grantData(int|string $donorId, int $officeId, array $overrides = []): array
{
    return array_merge([
        'donor_id' => $donorId, 'office_id' => $officeId, 'donor_reference' => 'FRF-001', 'title' => 'Food assistance',
        'amount' => 100000, 'currency' => 'ILS', 'start_date' => now()->subMonth()->toDateString(),
        'end_date' => now()->addYear()->toDateString(), 'status' => 'active',
    ], $overrides);
}

it('never lets allocations exceed the grant, on the web and in the API (AC-4)', function () {
    $grant = Grant::create(grantData($this->donor->id, $this->co->id));
    $a = $this->activeProject($this->co);
    $b = $this->activeProject($this->co);

    $this->actingAs($this->go)->post("/grants/{$grant->ulid}/allocations", ['project_id' => $a->ulid, 'amount' => 80000])->assertSessionHasNoErrors();
    $this->post("/grants/{$grant->ulid}/allocations", ['project_id' => $b->ulid, 'amount' => 30000])->assertSessionHasErrors('amount');

    Sanctum::actingAs($this->go, ['projects:read', 'projects:write']);
    $this->postJson("/api/v1/grants/{$grant->ulid}/allocations", ['project_id' => $b->ulid, 'amount' => 30000])->assertUnprocessable()->assertJsonValidationErrors('amount');
    $this->postJson("/api/v1/grants/{$grant->ulid}/allocations", ['project_id' => $b->ulid, 'amount' => 20000])->assertCreated()->assertJsonPath('data.amount', 20000);
    // Changing an existing allocation replaces it, so the project's own share does not count twice.
    $this->postJson("/api/v1/grants/{$grant->ulid}/allocations", ['project_id' => $a->ulid, 'amount' => 80000])->assertOk();

    expect($grant->allocated())->toBe(100000.0);
    $this->getJson("/api/v1/grants/{$grant->ulid}")->assertOk()->assertJsonPath('data.available', 0)->assertJsonPath('data.allocated_share', 100);
});

it('keeps the grant consistent with its allocations', function () {
    $grant = Grant::create(grantData($this->donor->id, $this->co->id));
    $project = $this->activeProject($this->co);
    $this->actingAs($this->go)->post("/grants/{$grant->ulid}/allocations", ['project_id' => $project->ulid, 'amount' => 60000]);

    $this->put("/grants/{$grant->ulid}", ['amount' => 50000])->assertSessionHasErrors('amount');
    $this->put("/grants/{$grant->ulid}", ['currency' => 'USD', 'exchange_rate' => 3.6])->assertSessionHasErrors('currency');
    // The only grant of an active project cannot be taken away.
    $this->delete("/grants/{$grant->ulid}/allocations/{$project->ulid}")->assertSessionHas('error');

    $grant->update(['status' => 'closed']);
    $other = $this->activeProject($this->co);
    $this->post("/grants/{$grant->ulid}/allocations", ['project_id' => $other->ulid, 'amount' => 1000])->assertSessionHas('error');
    expect($grant->allocations()->count())->toBe(1);
});

it('requires a funding grant before a project can be activated', function () {
    $project = $this->activeProject($this->co, ['status' => 'approved', 'budget' => 50000]);
    $director = $this->makeUser('country_director', $this->co);

    $this->actingAs($director)->post("/projects/{$project->ulid}/activate")->assertSessionHas('error');
    expect($project->fresh()->status->value)->toBe('approved');

    $this->fundProject($project, 50000);
    $this->post("/projects/{$project->ulid}/activate")->assertSessionHasNoErrors();
    expect($project->fresh()->status->value)->toBe('active');
});

it('shows grants only to staff whose office manages them or whose projects they fund', function () {
    $coGrant = Grant::create(grantData($this->donor->id, $this->co->id, ['donor_reference' => 'CO-1']));
    $funding = Grant::create(grantData($this->donor->id, $this->co->id, ['donor_reference' => 'CO-2']));
    $funding->allocations()->create(['project_id' => $this->activeProject($this->foA)->id, 'amount' => 1000]);

    $officerA = $this->makeUser('field_officer', $this->foA);
    $this->actingAs($officerA)->get('/grants')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Grants/Index')->has('grants.data', 1)->where('grants.data.0.donor_reference', 'CO-2'));
    $this->get("/grants/{$coGrant->ulid}")->assertNotFound();
    $this->get("/grants/{$funding->ulid}")->assertOk();
    // Seeing a grant is not managing it.
    $this->post("/grants/{$funding->ulid}/allocations", ['project_id' => 'x', 'amount' => 1])->assertForbidden();
    $this->post('/donors', ['name' => 'X', 'type' => 'other'])->assertForbidden();

    $this->actingAs($this->makeUser('country_director', $this->co))->get('/grants')
        ->assertInertia(fn ($page) => $page->has('grants.data', 2));
});

it('manages donors and grants through the API with the same rules as the web', function () {
    Sanctum::actingAs($this->go, ['projects:read', 'projects:write']);

    $donor = $this->postJson('/api/v1/donors', ['name' => 'Northland Agency (fictional)', 'type' => 'government', 'country' => 'Northland'])
        ->assertCreated()->json('data.id');
    $this->postJson('/api/v1/donors', ['name' => 'Northland Agency (fictional)', 'type' => 'government'])->assertUnprocessable();

    // A foreign-currency grant needs the shekel rate from its budget.
    $this->postJson('/api/v1/grants', grantData($donor, $this->co->id, ['currency' => 'EUR']))->assertUnprocessable()->assertJsonValidationErrors('exchange_rate');
    $id = $this->postJson('/api/v1/grants', grantData($donor, $this->co->id, ['currency' => 'EUR', 'exchange_rate' => 4]))
        ->assertCreated()->assertHeader('Location')->assertJsonPath('data.amount_ils', 400000)->json('data.id');
    $this->postJson('/api/v1/grants', grantData($donor, $this->co->id))->assertUnprocessable()->assertJsonValidationErrors('donor_reference');
    $this->patchJson("/api/v1/grants/{$id}", ['title' => 'Renamed'])->assertOk()->assertJsonPath('data.title', 'Renamed');
    $this->getJson('/api/v1/grants?filter[donor]='.$donor)->assertOk()->assertJsonCount(1, 'data');

    // A read-only token cannot write.
    Sanctum::actingAs($this->go, ['projects:read']);
    $this->getJson('/api/v1/donors')->assertOk();
    $this->postJson('/api/v1/donors', ['name' => 'Other', 'type' => 'other'])->assertForbidden();
    // A project manager can read grants but not manage them.
    Sanctum::actingAs($this->makeUser('project_manager', $this->co), ['projects:read', 'projects:write']);
    $this->patchJson("/api/v1/grants/{$id}", ['title' => 'X'])->assertForbidden();
});

it('shows a project\'s funding, the gap to its budget and a period warning', function () {
    $project = $this->activeProject($this->co, ['budget' => 400000, 'start_date' => now()->subMonth(), 'end_date' => now()->addYears(2)]);
    $usd = Grant::create(grantData($this->donor->id, $this->co->id, ['currency' => 'USD', 'exchange_rate' => 3.5, 'amount' => 100000]));
    $usd->allocations()->create(['project_id' => $project->id, 'amount' => 80000]);

    $this->actingAs($this->makeUser('project_manager', $this->co))->get("/projects/{$project->ulid}")->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('funding.funded', 280000)
            ->where('funding.gap', 120000)
            ->where('funding.share', 70)
            ->where('funding.outside_grant_period', true)   // the project runs a year past the grant
            ->where('project.data.donors', ['Fictional Relief Fund']));

    $this->get('/projects?donor='.$this->donor->ulid)->assertInertia(fn ($page) => $page->has('projects.data', 1));
    $this->get('/projects?donor=none')->assertInertia(fn ($page) => $page->has('projects.data', 0));
});

it('tracks donor report deadlines and alerts grants officers', function () {
    Notification::fake();
    $grant = Grant::create(grantData($this->donor->id, $this->co->id));
    $this->actingAs($this->go)->post("/grants/{$grant->ulid}/reports", ['type' => 'narrative', 'title' => 'Q1 report', 'due_date' => now()->subDays(2)->toDateString()]);
    $this->post("/grants/{$grant->ulid}/reports", ['type' => 'financial', 'title' => 'Final', 'due_date' => now()->addDays(7)->toDateString()]);
    $late = GrantReport::where('title', 'Q1 report')->first();
    expect($late->state())->toBe('overdue');

    $this->artisan('aid:daily-alerts')->assertSuccessful();
    Notification::assertSentTo($this->go, StaffAlert::class, fn ($n) => $n->type === 'grant_report_overdue');
    Notification::assertSentTo($this->go, StaffAlert::class, fn ($n) => $n->type === 'grant_report_due');

    $this->post("/grant-reports/{$late->ulid}/submit")->assertSessionHasNoErrors();
    expect($late->fresh()->state())->toBe('submitted');
    $this->post("/grant-reports/{$late->ulid}/submit")->assertSessionHas('error');
    $this->delete("/grant-reports/{$late->ulid}")->assertSessionHas('error');   // a sent report stays on record
    $this->get('/grants')->assertInertia(fn ($page) => $page->has('deadlines', 1)->where('deadlines.0.state', 'due_soon'));
    $this->assertDatabaseHas('audit_logs', ['action' => 'grant.report_submitted']);
});
