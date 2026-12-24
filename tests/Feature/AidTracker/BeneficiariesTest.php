<?php

use App\Modules\Beneficiaries\Actions\ManageEnrolment;
use App\Modules\Core\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(fn () => $this->setUpOrganisation());

it('stores phone and ID encrypted and finds them through the blind index', function () {
    $household = $this->makeHousehold($this->foA, ['phone' => '+970 59 912 3456', 'national_id' => '412345678']);
    $raw = DB::table('households')->find($household->id);

    expect($raw->phone)->not->toContain('3456')
        ->and($raw->phone_index)->toHaveLength(64)
        ->and($household->fresh()->phone)->toBe('+970 59 912 3456');

    Sanctum::actingAs($this->makeUser('field_officer', $this->foA), ['beneficiaries:read']);
    // Different formatting of the same number still matches (normalised before hashing).
    foreach (['0599123456', '+972599123456', '00970 599 123 456', '٠٥٩٩١٢٣٤٥٦'] as $format) {
        $this->getJson('/api/v1/households?filter[search]='.urlencode($format))->assertJsonCount(1, 'data');
    }
    $this->getJson('/api/v1/households?filter[search]=412 345 678')->assertJsonCount(1, 'data');
});

it('blocks a probable duplicate unless the user confirms it', function () {
    $this->makeHousehold($this->foA, ['phone' => '+970590001111']);
    Sanctum::actingAs($this->makeUser('field_officer', $this->foA), ['beneficiaries:read', 'beneficiaries:write']);
    $data = $this->householdData($this->foA, ['phone' => '059-000-1111']);

    $this->postJson('/api/v1/households', $data)->assertStatus(409)->assertJsonPath('code', 'possible_duplicate');
    $this->postJson('/api/v1/households', $data + ['confirm_not_duplicate' => true])->assertCreated();
});

it('requires consent and consistent household composition', function () {
    Sanctum::actingAs($this->makeUser('field_officer', $this->foA), ['beneficiaries:write']);

    // Gaza-specific formats: Palestinian mobile, 9-digit ID, locality inside its governorate.
    $this->postJson('/api/v1/households', $this->householdData($this->foA, ['phone' => '0791234567']))->assertJsonValidationErrors('phone');
    $this->postJson('/api/v1/households', $this->householdData($this->foA, ['national_id' => '12345']))->assertJsonValidationErrors('national_id');
    $this->postJson('/api/v1/households', $this->householdData($this->foA, ['governorate' => 'middle_area', 'district' => 'jabalia']))->assertJsonValidationErrors('district');

    $this->postJson('/api/v1/households', $this->householdData($this->foA, ['consent' => false]))->assertJsonValidationErrors('consent');
    $this->postJson('/api/v1/households', $this->householdData($this->foA, ['size' => 4, 'females' => 3, 'males' => 3]))->assertJsonValidationErrors('size');
});

it('masks names and numbers for users without personal-data permission, and logs reveals', function () {
    $household = $this->makeHousehold($this->foA, ['phone' => '+970591112222']);

    Sanctum::actingAs($this->makeUser('country_director', $this->co), ['beneficiaries:read', 'beneficiaries:reveal']);
    $this->getJson("/api/v1/households/{$household->ulid}")
        ->assertJsonPath('data.head_name', 'A. T. H.')
        ->assertJsonPath('data.phone_masked', '••••••••••222');
    $this->postJson("/api/v1/households/{$household->ulid}/reveal", ['field' => 'phone'])->assertForbidden();

    Sanctum::actingAs($this->makeUser('field_officer', $this->foA), ['beneficiaries:read', 'beneficiaries:reveal']);
    $this->postJson("/api/v1/households/{$household->ulid}/reveal", ['field' => 'phone'])->assertOk()->assertJsonPath('value', '+970591112222');
    expect(AuditLog::where('action', 'household.revealed')->where('channel', 'api')->count())->toBe(1);
});

it('enforces two-step eligibility with separation of duties', function () {
    $project = $this->activeProject($this->co);
    $household = $this->makeHousehold($this->foA);
    $actions = app(ManageEnrolment::class);
    $manager = $this->makeUser('project_manager', $this->co);
    $manager->givePermissionTo('beneficiaries.enrolments.verify'); // same person holds both permissions

    $enrolment = $actions->enrol($project, $household);
    $actions->verify($enrolment, $manager, true);

    Sanctum::actingAs($manager, ['beneficiaries:write']);
    $this->postJson("/api/v1/enrolments/{$enrolment->ulid}/decide", ['eligible' => true])
        ->assertStatus(409)->assertJsonPath('code', 'separation_of_duties_violation');

    Sanctum::actingAs($this->makeUser('project_manager', $this->co), ['beneficiaries:write']);
    $this->postJson("/api/v1/enrolments/{$enrolment->ulid}/decide", ['eligible' => true])->assertOk()->assertJsonPath('data.status', 'eligible');
    $this->postJson('/api/v1/enrolments', ['project_id' => $project->ulid, 'household_id' => $household->ulid])
        ->assertStatus(409)->assertJsonPath('code', 'already_enrolled');
});
