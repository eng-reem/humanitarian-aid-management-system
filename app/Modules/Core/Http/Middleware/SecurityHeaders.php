<?php

namespace App\Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser-side protections for every page:
 * - the app cannot be framed by another site (clickjacking);
 * - files are not re-interpreted as another type;
 * - full URLs (which can contain record ids) are not sent to other sites;
 * - camera, microphone and location are off;
 * - pages for signed-in users are not kept in shared or browser caches (personal data).
 *   The offline distribution page stores its own copy on purpose, through the Cache API;
 * - Content-Security-Policy: scripts only from this server, plus the one inline script
 *   (Ziggy's route list) carrying a nonce that changes on every response. Inline style
 *   attributes stay allowed: Vue bindings, Leaflet and the charts set them.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);
        $headers = $response->headers;
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $headers->set('Content-Security-Policy', self::policy($nonce));
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        if ($request->user() && ! $headers->has('Content-Disposition')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    public static function policy(string $nonce): string
    {
        // With `npm run dev`, scripts and styles come from the Vite server, with live reload over a websocket.
        $dev = Vite::isRunningHot() ? trim((string) @file_get_contents(public_path('hot'))) : '';
        $devWs = $dev ? preg_replace('#^http#', 'ws', $dev) : '';

        return implode('; ', [
            "default-src 'self'",
            trim("script-src 'self' 'nonce-{$nonce}' {$dev}"),
            trim("style-src 'self' 'unsafe-inline' {$dev}"),
            "img-src 'self' data: blob: https://*.tile.openstreetmap.org",
            "font-src 'self' data:",
            trim("connect-src 'self' {$dev} {$devWs}"),
            "worker-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
