<?php

use App\Http\Middleware\BootstrapTenantContext;
use App\Http\Middleware\CorrelationId;
use App\Http\Middleware\EnforcePlanLimit;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            BootstrapTenantContext::class,
            CorrelationId::class,
        ]);

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'platform' => EnsurePlatformStaff::class,
            'permission' => EnsurePermission::class,
            'plan.limit' => EnforcePlanLimit::class,
        ]);

        $middleware->throttleApi('api');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
    })->create();
