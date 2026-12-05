<?php

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\ResolveTenantSession;
use App\Http\Middleware\ResolveTenantContext;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TenantIsolation;
use App\Http\Middleware\AuditMutations;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant.session' => ResolveTenantSession::class,
            'tenant.context' => ResolveTenantContext::class,
            'permission' => CheckPermission::class,
            'tenant.isolation' => TenantIsolation::class,
            'security.headers' => SecurityHeaders::class,
            'audit.mutations' => AuditMutations::class,
        ]);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(AuditMutations::class);
        $middleware->append(TenantIsolation::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();
