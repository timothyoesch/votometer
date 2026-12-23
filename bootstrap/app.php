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
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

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

        // Our own error pages instead of Laravel's (D-113). With debug on,
        // a server error (500) keeps the stack trace.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if ($request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return $response;
            }

            if ($status === 419) {
                Inertia::flash('toast', ['type' => 'warning', 'message' => __('errors.page_expired')]);

                return back();
            }

            if (! in_array($status, [403, 404, 429, 500, 503], true) || ($status === 500 && config('app.debug'))) {
                return $response;
            }

            return Inertia::render('Error', ['status' => $status])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
