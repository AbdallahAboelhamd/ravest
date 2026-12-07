<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Suspended users keep valid tokens — enforce status on every API call.
        $middleware->prependToGroup('api', AssignRequestId::class);
        $middleware->appendToGroup('api', EnsureUserIsActive::class);

        // Behind a load balancer / reverse proxy the real client IP lives in
        // X-Forwarded-For. Trust ONLY the proxies listed in TRUSTED_PROXIES —
        // an empty value (default) means we trust no proxy, so any direct
        // client cannot spoof XFF to bypass throttles.
        // NOTE: env() works here because this runs before config:cache.
        $trusted = array_values(array_filter(array_map(
            'trim', explode(',', (string) env('TRUSTED_PROXIES', ''))
        )));
        $middleware->trustProxies(at: $trusted);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
