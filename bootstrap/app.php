<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureValidTenantToken;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdempotencyMiddleware;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        then: function (): void {
            Route::middleware('web')
                ->prefix('central')
                ->group(base_path('routes/central.php'));

            Route::middleware('web')
                ->prefix('portal')
                ->group(base_path('routes/portal.php'));
        },
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('portal*')) {
                return route('portal.login');
            }

            return route('landlord.login');
        });

        $middleware->web(append: [
            SetLocaleMiddleware::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->api(append: [
            SetLocaleMiddleware::class,
        ]);

        $middleware->priority([
            SetLocaleMiddleware::class,
            IdentifyTenant::class,
            SubstituteBindings::class,
            Authenticate::class,
            EnsureValidTenantToken::class,
            IdempotencyMiddleware::class,
        ]);

        $middleware->alias([
            'tenant' => IdentifyTenant::class,
            'tenant.token' => EnsureValidTenantToken::class,
            'idempotent' => IdempotencyMiddleware::class,
            'locale' => SetLocaleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
