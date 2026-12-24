<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Support\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users whose role requires two-step sign-in (config aid.two_factor) are sent to set it up
 * before they can open anything else. Signing out, switching language and the setup page stay open.
 */
class RequireTwoFactor
{
    private const OPEN = ['settings/two-factor', 'settings/two-factor/*', 'logout', 'locale/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $request->is(...self::OPEN) && TwoFactor::requiredFor($user) && ! TwoFactor::enabled($user)) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => __('auth.two_factor_setup_required'), 'code' => 'two_factor_setup_required'], 403);
            }

            return redirect()->route('two-factor.edit')->with('error', __('auth.two_factor_setup_required'));
        }

        return $next($request);
    }
}
