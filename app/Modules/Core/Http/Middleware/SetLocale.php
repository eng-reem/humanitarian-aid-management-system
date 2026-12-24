<?php

namespace App\Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * API: the Accept-Language header decides (FR-API-10).
 * Web: user preference → session → browser language → English.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->is('api/*')) {
            $locale = $request->headers->has('Accept-Language') ? $request->getPreferredLanguage(['en', 'ar']) : 'en';
        } else {
            $locale = $request->user()?->locale ?? session('locale') ?? $request->getPreferredLanguage(['en', 'ar']) ?? 'en';
        }
        app()->setLocale(in_array($locale, ['ar', 'en'], true) ? $locale : 'en');

        return $next($request);
    }
}
