<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->appendToGroup('web', [\App\Http\Middleware\SetLocale::class, \App\Http\Middleware\SecurityHeaders::class]);
        $middleware->prependToPriorityList(IlluminateRoutingMiddlewareSubstituteBindings::class, AppHttpMiddlewareSetLocale::class);
        $middleware->alias([
            'ohon.ready' => \App\Http\Middleware\EnsureAccountReady::class,
            'ohon.orgwide' => \App\Http\Middleware\EnsureOrgWide::class,
            'center' => \App\Http\Middleware\EnsureCenterManager::class,
            'portal' => \App\Http\Middleware\EnsurePortalEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
