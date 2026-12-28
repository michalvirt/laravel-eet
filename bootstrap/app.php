<?php

use App\Http\Middleware\EnforceSessionLimits;
use App\Http\Middleware\EnsureCompany;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireAdminTwoFactor;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '127.0.0.1');
        $middleware->trustHosts(at: ['localhost', '127.0.0.1'], subdomains: false);
        $middleware->web(append: [
            EnsurePasswordChanged::class,
            HandleInertiaRequests::class,
        ]);
        $middleware->prepend(SecurityHeaders::class);
        $middleware->alias([
            'company' => EnsureCompany::class,
            'admin.2fa' => RequireAdminTwoFactor::class,
            'session.limits' => EnforceSessionLimits::class,
        ]);
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            EnsureCompany::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
