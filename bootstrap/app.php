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
        $middleware->alias(['workspace.required' => \App\Http\Middleware\RequireWorkspace::class, 'api.token' => \App\Http\Middleware\ApiAuthenticate::class, 'superadmin' => \App\Http\Middleware\EnsurePlatformAdmin::class]);
        // The token must be read (and the workspace set) before the request limit is counted and before a record is looked up.
        $middleware->prependToPriorityList(before: \Illuminate\Routing\Middleware\SubstituteBindings::class, prepend: \App\Http\Middleware\ApiAuthenticate::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);   // global, so a 404 for an unknown path is covered too
        $middleware->appendToGroup('web', \App\Http\Middleware\SweepDueRetries::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\SetLocale::class);   // the page's language: own choice, cookie, browser, English
        $middleware->prependToGroup('web', \App\Http\Middleware\CleanQueryInput::class);
        $middleware->appendToGroup('api', \App\Http\Middleware\SweepDueRetries::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A form that is sent back after a validation error carries what was typed, but never secrets: they would end up in the session store.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'token', 'access_token', 'secret']);
        // A page left open too long: send the person back to the form with what they typed (never passwords) instead of a dead-end page.
        $exceptions->render(function (\Illuminate\Session\TokenMismatchException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return null;
            }
            if ($request->routeIs('logout')) {
                return redirect()->route('login')->with('status', 'You were signed out.');
            }

            return redirect()->back(fallback: url('/'))->withInput($request->except('password', 'password_confirmation', 'current_password', '_token'))
                ->with('error', 'Your page was open for too long. Please try again.');
        });
        // Too many attempts on a form: say how long to wait, on the form itself, instead of a dead-end page.
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*') || ! $request->isMethod('POST') || ! $request->headers->get('referer')) {
                return null;
            }
            $wait = (int) ($e->getHeaders()['Retry-After'] ?? 60);

            return redirect()->back()->withInput($request->except('password', 'password_confirmation', 'current_password', '_token'))
                ->with('error', 'Too many attempts. Try again in '.($wait < 90 ? $wait.' seconds' : (int) ceil($wait / 60).' minutes').'.');
        });
        // An emailed verification link that expired or belongs to someone else: say so and offer a new one.
        $exceptions->render(function (\Illuminate\Routing\Exceptions\InvalidSignatureException $e, Request $request) {
            if ($request->routeIs('verification.verify') && $request->user()) {
                return redirect()->route('verification.notice')->with('error', 'That link has expired or is not for this account. Ask for a new one below.');
            }

            return null;
        });
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e, Request $request) {
            if ($request->routeIs('verification.verify') && $request->user()) {
                return redirect()->route('verification.notice')->with('error', 'That link has expired or is not for this account. Ask for a new one below.');
            }

            return null;
        });
        // The REST API (/api/v1, token requests) answers every refusal in one shape.
        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, Request $request) {
            return $request->attributes->get('api') ? \App\Http\Api\ApiError::response(422, 'validation_failed', 'Some fields are not valid.', $e->errors()) : null;
        });
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            return $request->attributes->get('api') || $request->is('api/v1/*') ? \App\Http\Api\ApiError::response(404, 'not_found', 'Nothing was found at this address.') : null;
        });
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e, Request $request) {
            return $request->attributes->get('api') ? \App\Http\Api\ApiError::response(403, 'forbidden', 'Your role does not allow this.') : null;
        });
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            return $request->attributes->get('api') ? \App\Http\Api\ApiError::response(429, 'too_many_requests', 'Too many requests. Wait and try again.', headers: $e->getHeaders()) : null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
