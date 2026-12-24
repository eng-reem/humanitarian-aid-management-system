<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
            'demoAccounts' => app()->isLocal() && config('aid.demo_logins')
                ? \App\Models\User::where('email', 'like', '%@gri.example')->where('is_active', true)->with('roles')->orderBy('id')->get()
                    ->map(fn ($u) => ['email' => $u->email, 'name' => $u->name, 'role' => __('role.'.($u->roles->first()?->name ?? 'viewer'))])
                : [],
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $request->authenticate();

        if (\App\Modules\Core\Support\TwoFactor::enabled($user)) {
            // Password is right; the code comes next. Nobody is signed in until then.
            $request->session()->put('two_factor', [
                'id' => $user->id, 'remember' => $request->boolean('remember'),
                'expires' => now()->addMinutes(config('aid.two_factor.challenge_minutes', 5))->timestamp,
            ]);

            return to_route('two-factor.challenge');
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
