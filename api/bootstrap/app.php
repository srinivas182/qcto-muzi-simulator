<?php

declare(strict_types=1);

use App\Http\Middleware\BlockAttackers;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureConsented;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\EnsureProviderOpen;
use App\Http\Middleware\EnsureRecentlyConfirmed;
use App\Http\Middleware\EnsureTwoStepSetUp;
use App\Http\Middleware\PlatformContext;
use App\Http\Middleware\ResolveSupportSession;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\ScanUploads;
use App\Http\Middleware\ThrottlePerRoute;
use App\Http\Middleware\WebTokenCookie;
use App\Security\TrustedProxies;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::group([], base_path('routes/site.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'platform' => PlatformContext::class,
            'platform.staff' => EnsurePlatformStaff::class,
            'active' => EnsureActiveUser::class,
            'consented' => EnsureConsented::class,
            'permission' => EnsurePermission::class,
            'support' => ResolveSupportSession::class,
            'provider.open' => EnsureProviderOpen::class,
            'two_step' => EnsureTwoStepSetUp::class, // SEC-1d
            'confirmed' => EnsureRecentlyConfirmed::class, // SEC-3: "confirm it's you" before risky actions
            'throttle' => ThrottlePerRoute::class, // each action its own limit (story run, 29 Dec 2026)
        ]);

        // The tenant/platform context must be set before authentication, so row-level security
        // decides whether a token's user is visible at this address at all.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ResolveTenant::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: PlatformContext::class);
        // The web app's sign-in cookie becomes the bearer token before anything else looks for one.
        $middleware->api(prepend: WebTokenCookie::class);
        // SEC-4: the visitor's real address behind Cloudflare and the edge server (rate limits, blocks, evidence stamps).
        $middleware->trustProxies(at: TrustedProxies::all());
        // SEC-4: blocked addresses are refused before anything else; refused answers are counted.
        $middleware->append(BlockAttackers::class); // global (after the real address is known), so unknown paths (404) count too
        $middleware->append(ScanUploads::class); // SEC-5: every uploaded file is checked before any controller sees it
        $middleware->prependToPriorityList(before: ResolveTenant::class, prepend: WebTokenCookie::class);
        // HQ support tokens are recognised after the tenant is known and before the user is loaded.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ResolveSupportSession::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
