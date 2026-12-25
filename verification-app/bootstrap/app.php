<?php

use App\Http\Middleware\AbsoluteSessionTimeout;
use App\Http\Middleware\DisableRememberMe;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureTwoFactorConfigured;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleAccountRecovery;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Listeners are registered explicitly (AppServiceProvider), so automatic
    // discovery is off: having both would record every event twice.
    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['sidebar_state']);

        // No trusted proxies: on cPanel the app is served directly, and trusting
        // X-Forwarded-* headers would let a visitor fake their IP address in the
        // audit log and sidestep the sign-in lockout. Add only if a real proxy
        // (e.g. a load balancer) is put in front of the app.

        $middleware->web(append: [
            SecurityHeaders::class,
            ThrottleAccountRecovery::class,
            DisableRememberMe::class,
            EnsureActiveUser::class,
            AbsoluteSessionTimeout::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'mfa' => EnsureTwoFactorConfigured::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
