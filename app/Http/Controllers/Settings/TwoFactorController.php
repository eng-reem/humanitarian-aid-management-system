<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\Audit;
use App\Modules\Core\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The user's own two-step sign-in: turn on (scan, then confirm with a code), new recovery codes, turn off.
 * Every change asks for the current password, and is audited.
 */
class TwoFactorController extends Controller
{
    public function edit(Request $request, TwoFactor $twoFactor): Response
    {
        $user = $request->user();
        $pending = ! TwoFactor::enabled($user) && $user->two_factor_secret;

        return Inertia::render('settings/TwoFactor', [
            'enabled' => (bool) TwoFactor::enabled($user),
            'required' => TwoFactor::requiredFor($user),
            'requiredRole' => $user->hasAnyRole(config('aid.two_factor.required_roles', [])),
            'recoveryLeft' => count($user->two_factor_recovery_codes ?? []),
            // Shown once, right after they were made (flashed, never stored in plain text).
            'recoveryCodes' => $request->session()->get('recovery_codes'),
            'setup' => $pending ? [
                'qr' => $twoFactor->qrDataUri($user, $user->two_factor_secret),
                'key' => trim(chunk_split($user->two_factor_secret, 4, ' ')),
            ] : null,
        ]);
    }

    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['current_password' => 'required|current_password']);
        $user = $request->user();
        if (TwoFactor::enabled($user)) {
            return back()->with('error', __('auth.two_factor_already_on'));
        }
        $user->forceFill(['two_factor_secret' => $twoFactor->newSecret(), 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();

        return back();
    }

    public function confirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['code' => 'required|string|max:12']);
        $user = $request->user();
        if (TwoFactor::enabled($user) || ! $user->two_factor_secret) {
            return back();
        }
        if (! $twoFactor->verifyCode($user, $request->input('code'))) {
            return back()->withErrors(['code' => __('auth.two_factor_failed')]);
        }
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $codes = $twoFactor->newRecoveryCodes($user);
        Audit::record('auth.two_factor_enabled', $user, [], $user->id);

        return back()->with('recovery_codes', $codes)->with('success', __('auth.two_factor_enabled'));
    }

    public function recoveryCodes(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['current_password' => 'required|current_password']);
        $user = $request->user();
        abort_unless(TwoFactor::enabled($user), 404);
        $codes = $twoFactor->newRecoveryCodes($user);
        Audit::record('auth.recovery_codes_renewed', $user, [], $user->id);

        return back()->with('recovery_codes', $codes);
    }

    public function destroy(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['current_password' => 'required|current_password']);
        $user = $request->user();
        if (TwoFactor::requiredFor($user) && TwoFactor::enabled($user)) {
            return back()->with('error', __('auth.two_factor_required_for_role'));
        }
        $wasOn = TwoFactor::enabled($user);
        $twoFactor->disable($user);
        if ($wasOn) {
            Audit::record('auth.two_factor_disabled', $user, [], $user->id);
        }

        return back()->with('success', __('messages.saved'));
    }
}
