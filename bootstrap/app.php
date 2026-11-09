<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Hosted behind a TLS-terminating proxy (Render and similar): trust it so URLs and cookies use https.
        $middleware->trustProxies(at: '*');
        // Someone who is already signed in and opens a guest page (sign-in, sign-up) is sent to Today.
        $middleware->redirectUsersTo('/today');
        // The workspace must be known before route-model binding, so it joins the web group and is ordered ahead of SubstituteBindings.
        $middleware->appendToGroup('web', \App\Http\Middleware\ResolveWorkspace::class);
        $middleware->prependToPriorityList(before: \Illuminate\Routing\Middleware\SubstituteBindings::class, prepend: \App\Http\Middleware\ResolveWorkspace::class);
        $middleware->alias(['workspace.required' => \App\Http\Middleware\RequireWorkspace::class]);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);   // global, so a 404 for an unknown path is covered too
        $middleware->appendToGroup('web', \App\Http\Middleware\SweepDueRetries::class);
        $middleware->prependToGroup('web', \App\Http\Middleware\CleanQueryInput::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\SweepDueRetries::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A form that is sent back after a validation error carries what was typed, but never secrets: they would end up in the session store.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'token', 'access_token', 'secret']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
