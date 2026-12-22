<?php

use App\Http\Middleware\EnsureTermsAccepted;
use App\Http\Middleware\EnsureTwoFactorIsEnabled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForgetCurrentWorkspace;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveGuest;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\RestrictCommitteeContent;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The app runs behind Caddy (docs/deploy.md); its port is only bound to
        // localhost, so requests from private addresses come from the proxy.
        $middleware->trustProxies(at: ['127.0.0.1', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7']);

        $middleware->append(SecurityHeaders::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'workspace' => ResolveWorkspace::class,
            'guest-of-affair' => ResolveGuest::class,
            'two-factor.required' => EnsureTwoFactorIsEnabled::class,
            'terms.accepted' => EnsureTermsAccepted::class,
        ]);

        $middleware->web(prepend: [
            ForgetCurrentWorkspace::class,
            RestrictCommitteeContent::class,
        ]);

        $middleware->web(append: [
            EnsureUserIsActive::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Log deactivated users out before any auth check answers 403
        // (the Filament panel doesn't run the "web" group).
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EnsureUserIsActive::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
