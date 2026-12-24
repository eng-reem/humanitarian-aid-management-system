<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Support\Audit;
use App\Modules\Core\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Second step of sign-in: a code from the authenticator app, or one recovery code. */
class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return to_route('login');
        }

        return Inertia::render('auth/TwoFactorChallenge');
    }

    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return to_route('login')->with('status', __('auth.two_factor_expired'));
        }
        $data = $request->validate(['code' => 'nullable|string|max:12', 'recovery_code' => 'nullable|string|max:20']);

        $key = 'two-factor:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key), 'minutes' => 1])]);
        }

        $method = filled($data['recovery_code'] ?? null) ? 'recovery_code' : 'code';
        $ok = $method === 'recovery_code'
            ? $twoFactor->useRecoveryCode($user, $data['recovery_code'])
            : $twoFactor->verifyCode($user, $data['code'] ?? null);
        if (! $ok) {
            RateLimiter::hit($key, 60);
            Audit::record('auth.two_factor_failed', $user, ['method' => $method], $user->id);
            throw ValidationException::withMessages([$method => __('auth.two_factor_failed')]);
        }

        RateLimiter::clear($key);
        $remember = (bool) $request->session()->pull('two_factor.remember');
        $request->session()->forget('two_factor');
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        Audit::record('auth.two_factor_passed', $user, ['method' => $method], $user->id);

        $redirect = redirect()->intended(route('dashboard', absolute: false));
        if ($method === 'recovery_code') {
            $left = count($user->two_factor_recovery_codes ?? []);
            $redirect->with('error', __('auth.recovery_code_used', ['count' => $left]));
        }

        return $redirect;
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('two_factor');
        if (! $pending || ($pending['expires'] ?? 0) < now()->timestamp) {
            $request->session()->forget('two_factor');

            return null;
        }
        $user = User::find($pending['id']);

        return $user && $user->is_active !== false && TwoFactor::enabled($user) ? $user : null;
    }
}
