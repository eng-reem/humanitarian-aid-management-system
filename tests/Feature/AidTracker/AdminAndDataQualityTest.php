<?php

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use App\Modules\DataQuality\Actions\DetectDuplicates;
use App\Modules\DataQuality\Models\DuplicateCandidate;
use App\Modules\DataQuality\Support\ArabicName;
use App\Modules\Distributions\Actions\GenerateRecipientList;
use App\Modules\Distributions\Models\Distribution;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(function () {
    $this->setUpOrganisation();
    $this->admin = $this->makeUser('system_admin', $this->hq);
});

/* ---------- User management ---------- */

it('lets an administrator create users with a role that fits the office type', function () {
    $this->actingAs($this->admin);
    $data = ['name' => 'Fictional Officer', 'email' => 'new.officer@gri.example', 'office_id' => $this->foA->id, 'role' => 'field_officer', 'password' => 'Temp-pass-2027'];

    $this->post('/users', array_merge($data, ['office_id' => $this->co->id]))->assertSessionHas('error', __('errors.role_office_mismatch'));
    $this->post('/users', array_merge($data, ['password' => 'short']))->assertSessionHasErrors('password');
    $this->post('/users', $data)->assertRedirect('/users');

    $user = User::where('email', 'new.officer@gri.example')->first();
    expect($user->hasRole('field_officer'))->toBeTrue()->and($user->office_id)->toBe($this->foA->id);

    // Granting a privileged role is highlighted in the audit log.
    $this->put("/users/{$user->id}", ['role' => 'system_admin'])->assertRedirect('/users');
    expect(AuditLog::where('action', 'user.privileged_role_granted')->where('subject_id', $user->id)->exists())->toBeTrue();

    $this->actingAs($this->makeUser('project_manager', $this->co))->get('/users')->assertForbidden();
});

it('signs a deactivated user out everywhere and blocks login and API access', function () {
    $officer = $this->makeUser('field_officer', $this->foA);
    $officer->update(['password' => 'Temp-pass-2027']);
    $token = $officer->createToken('phone', ['beneficiaries:read'])->plainTextToken;

    $this->actingAs($this->admin)->put("/users/{$officer->id}", ['is_active' => false])->assertRedirect('/users');
    expect($officer->fresh()->is_active)->toBeFalse()
        ->and($officer->tokens()->count())->toBe(0)
        ->and(AuditLog::where('action', 'user.deactivated')->exists())->toBeTrue();

    auth()->logout();
    $this->post('/login', ['email' => $officer->email, 'password' => 'Temp-pass-2027'])->assertSessionHasErrors('email');
    $this->assertGuest();
    // An open session is ended at the next request.
    $this->actingAs($officer->fresh())->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
    $this->withToken($token)->getJson('/api/v1/households')->assertUnauthorized();
});

it('never lets an administrator lock themselves out or remove the last administrator', function () {
    $this->actingAs($this->admin);
    $this->put("/users/{$this->admin->id}", ['is_active' => false])->assertSessionHas('error', __('errors.cannot_change_self'));
    $this->put("/users/{$this->admin->id}", ['role' => 'viewer'])->assertSessionHas('error', __('errors.cannot_change_self'));

    $other = $this->makeUser('system_admin', $this->hq);
    $this->actingAs($other)->put("/users/{$this->admin->id}", ['role' => 'viewer'])->assertRedirect('/users');
    // $other is now the only active admin, and nobody else can remove them.
    $this->actingAs($this->makeUser('system_admin', $this->hq));
    $this->put("/users/{$other->id}", ['is_active' => false])->assertRedirect('/users');
    expect(fn () => app(\App\Modules\Organisation\Actions\ManageUser::class)->update(User::role('system_admin')->where('is_active', true)->first(), ['is_active' => false], $this->admin))
        ->toThrow(\App\Modules\Core\Exceptions\BusinessRuleException::class);
});

/* ---------- Data quality ---------- */

it('normalises Arabic spelling variants of the same name', function () {
    expect(ArabicName::normalise('أحمد عبد الله النجّار'))->toBe(ArabicName::normalise('احمد عبدالله النجار'))
        ->and(ArabicName::shortKey('فاطمة مصطفى أبو عودة'))->toBe(ArabicName::shortKey('فاطمه ابوعوده'))
        ->and(ArabicName::shortKey('فاطمة أبو عودة'))->not->toBe(ArabicName::shortKey('فاطمة النجار'));
});

it('finds a family registered again in another office and excludes the duplicate once confirmed', function () {
    $project = $this->activeProject($this->co);
    $first = $this->makeHousehold($this->foA, ['head_name' => 'فاطمة مصطفى أبو عودة', 'head_birth_year' => 1984, 'national_id' => '411111111']);
    $again = $this->makeHousehold($this->foB, ['head_name' => 'فاطمه ابوعوده', 'head_birth_year' => 1985, 'national_id' => '411111111', 'confirm_not_duplicate' => true]);
    $namesake = $this->makeHousehold($this->foB, ['head_name' => 'فاطمة أبو عودة', 'head_birth_year' => 1960]); // birth year too far
    foreach ([$first, $again, $namesake] as $h) {
        $this->makeEligible($project, $h);
    }

    expect(app(DetectDuplicates::class)->run())->toBe(1);
    $candidate = DuplicateCandidate::first();
    expect($candidate->reasons)->toEqualCanonicalizing(['national_id', 'name'])->and($candidate->score)->toBe(90)
        ->and(app(DetectDuplicates::class)->run())->toBe(0); // never raised twice

    // A field officer sees only one side, so the pair is not shown to them.
    expect(DuplicateCandidate::visibleTo($this->makeUser('field_officer', $this->foA))->count())->toBe(0);

    $pm = $this->makeUser('project_manager', $this->co);
    $this->actingAs($pm)->post("/data-quality/duplicates/{$candidate->id}", ['decision' => 'keep_a'])->assertSessionHas('success');
    expect($again->fresh())->status->toBe('duplicate')->duplicate_of_id->toBe($first->id);

    // The duplicate is left out of new distribution lists.
    $distribution = Distribution::create(['ulid' => (string) str()->ulid(), 'code' => 'DST-T', 'project_id' => $project->id, 'title' => 'T', 'modality' => 'food_parcel',
        'status' => 'draft', 'planned_date' => now(), 'location' => 'x', 'items_per_household' => 1, 'created_by' => $pm->id]);
    expect(app(GenerateRecipientList::class)->handle($distribution))->toBe(2);

    // Undo restores the household.
    $this->post("/data-quality/duplicates/{$candidate->id}", ['decision' => 'undo'])->assertSessionHas('success');
    expect($again->fresh()->status)->toBe('active')->and($candidate->fresh()->status)->toBe('pending');

    $this->actingAs($this->makeUser('field_officer', $this->foA))->post("/data-quality/duplicates/{$candidate->id}", ['decision' => 'not_duplicate'])->assertForbidden();
});

it('shows data-quality checks within the user scope', function () {
    $this->makeHousehold($this->foA, ['phone' => null]);
    $this->makeHousehold($this->foB, ['phone' => null]);

    $checks = fn ($user) => collect($this->actingAs($user)->get('/data-quality')->assertOk()->viewData('page')['props']['checks'])->keyBy('key');
    expect($checks($this->makeUser('project_manager', $this->co))['missing_phone']['count'])->toBe(2)
        ->and($checks($this->makeUser('field_officer', $this->foA))['missing_phone']['count'])->toBe(1);
    $this->actingAs($this->makeUser('viewer', $this->co))->get('/data-quality')->assertForbidden();
});

it('lists demo accounts on the login page only in local mode', function () {
    $this->makeUser('viewer', $this->co)->update(['email' => 'demo.viewer@gri.example']);
    $this->app['env'] = 'production';
    $this->get('/login')->assertInertia(fn ($page) => $page->where('demoAccounts', []));
    $this->app['env'] = 'local';
    $this->get('/login')->assertInertia(fn ($page) => $page->where('demoAccounts.0.email', 'demo.viewer@gri.example'));
});
