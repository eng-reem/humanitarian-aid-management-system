<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Core\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Behind a reverse proxy (Codespaces, a load balancer) set TRUSTED_PROXIES so links and assets use https.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : explode(',', $proxies));
        }
        $middleware->web(append: [
            \App\Modules\Core\Http\Middleware\EnsureUserIsActive::class,
            \App\Modules\Core\Http\Middleware\RequireTwoFactor::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            \App\Modules\Core\Http\Middleware\SecurityHeaders::class,
        ]);
        $middleware->api(append: [SetLocale::class, \App\Modules\Core\Http\Middleware\EnsureUserIsActive::class, \App\Modules\Core\Http\Middleware\SecurityHeaders::class]);
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The API always answers in JSON, even for 404/403/500.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();
