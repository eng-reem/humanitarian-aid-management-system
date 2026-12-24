<?php

use App\Models\User;
use App\Modules\Core\Support\TwoFactor;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\AidTracker\AidTestHelpers;

uses(AidTestHelpers::class);

beforeEach(fn () => $this->setUpOrganisation());

/** Turns two-step sign-in on through the settings pages; returns [secret, recovery codes]. */
function enableTwoFactor($test, User $user): array
{
    $test->actingAs($user)->post('/settings/two-factor', ['current_password' => 'password'])->assertRedirect();
    $secret = $user->fresh()->two_factor_secret;
    $res = $test->actingAs($user)->post('/settings/two-factor/confirm', ['code' => (new Google2FA)->getCurrentOtp($secret)]);
    $codes = session('recovery_codes');
    $test->post('/logout');

    return [$secret, $codes];
}

/** A valid code from the next time step: not the one already used. */
function nextCode(string $secret): string
{
    $g = new Google2FA;

    return $g->oathTotp($secret, $g->getTimestamp() + 1);
}

it('turns on with the app code, keeps the secret encrypted and shows recovery codes once as hashes', function () {
    $user = $this->makeUser('field_officer', $this->foA);
    [$secret, $codes] = enableTwoFactor($this, $user);

    $user->refresh();
    expect($user->two_factor_confirmed_at)->not->toBeNull()
        ->and($codes)->toHaveCount(8)
        ->and(DB::table('users')->where('id', $user->id)->value('two_factor_secret'))->not->toContain($secret)
        ->and(json_encode($user->two_factor_recovery_codes))->not->toContain($codes[0])
        ->and(DB::table('audit_logs')->where('action', 'auth.two_factor_enabled')->exists())->toBeTrue();
    // A wrong code does not turn it on.
    $other = $this->makeUser('field_officer', $this->foA);
    $this->actingAs($other)->post('/settings/two-factor', ['current_password' => 'password']);
    $this->actingAs($other)->post('/settings/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
    expect($other->fresh()->two_factor_confirmed_at)->toBeNull();
});

it('asks for the code after the password, and signs in only with a valid one, used once', function () {
    $user = $this->makeUser('field_officer', $this->foA);
    [$secret] = enableTwoFactor($this, $user);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
    $this->get('/dashboard')->assertRedirect('/login');

    $this->post('/two-factor-challenge', ['code' => '123456'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $code = nextCode($secret);
    $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);

    // The same code cannot be used again, even within its 30 seconds.
    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('accepts each recovery code once, and the challenge expires', function () {
    $user = $this->makeUser('field_officer', $this->foA);
    [, $codes] = enableTwoFactor($this, $user);

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['recovery_code' => strtoupper($codes[0])])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->two_factor_recovery_codes)->toHaveCount(7);

    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');

    $this->travel(6)->minutes();
    $this->post('/two-factor-challenge', ['recovery_code' => $codes[1]])->assertRedirect('/login');
    $this->assertGuest();
    $this->get('/two-factor-challenge')->assertRedirect('/login');
});

it('locks the code step after five wrong tries', function () {
    $user = $this->makeUser('field_officer', $this->foA);
    [$secret] = enableTwoFactor($this, $user);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    foreach (range(1, 5) as $i) {
        $this->post('/two-factor-challenge', ['code' => '00000'.$i]);
    }
    $this->post('/two-factor-challenge', ['code' => nextCode($secret)])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('requires the code for API tokens too', function () {
    $user = $this->makeUser('field_officer', $this->foA);
    [$secret] = enableTwoFactor($this, $user);
    $body = ['email' => $user->email, 'password' => 'password', 'device_name' => 'tablet'];

    $this->postJson('/api/v1/auth/tokens', $body)->assertStatus(422)->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/auth/tokens', $body + ['code' => nextCode($secret)])->assertCreated();
});

it('sends required roles to set it up first, on the web and in the API, when enforced', function () {
    config(['aid.two_factor.enforce' => true]);
    $pm = $this->makeUser('system_admin', $this->co);
    $officer = $this->makeUser('project_manager', $this->co);

    $this->actingAs($pm)->get('/dashboard')->assertRedirect('/settings/two-factor');
    $this->actingAs($pm)->get('/settings/two-factor')->assertOk();
    $this->actingAs($officer)->get('/dashboard')->assertOk();   // optional for this role
    $this->postJson('/api/v1/auth/tokens', ['email' => $pm->email, 'password' => 'password', 'device_name' => 'x'])
        ->assertStatus(403)->assertJson(['code' => 'two_factor_setup_required']);

    [$secret] = enableTwoFactor($this, $pm);
    $this->actingAs($pm->fresh())->get('/dashboard')->assertOk();
    // Cannot be turned off while required.
    $this->actingAs($pm->fresh())->delete('/settings/two-factor', ['current_password' => 'password'])->assertSessionHas('error');
    expect(TwoFactor::enabled($pm->fresh()))->toBeTrue();
});

it('needs the password to turn off or renew, and lets an administrator reset someone else', function () {
    $admin = $this->makeUser('system_admin', $this->co);
    $user = $this->makeUser('field_officer', $this->foA);
    enableTwoFactor($this, $user);

    $this->actingAs($user->fresh())->delete('/settings/two-factor', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
    expect(TwoFactor::enabled($user->fresh()))->toBeTrue();

    $this->actingAs($this->makeUser('field_officer', $this->foA))->post("/users/{$user->id}/two-factor/reset")->assertForbidden();
    $this->actingAs($admin)->post("/users/{$admin->id}/two-factor/reset")->assertSessionHas('error');
    $this->actingAs($admin)->post("/users/{$user->id}/two-factor/reset")->assertSessionHas('success');
    expect(TwoFactor::enabled($user->fresh()))->toBeFalse()
        ->and(DB::table('audit_logs')->where('action', 'auth.two_factor_reset')->exists())->toBeTrue();
    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
});
