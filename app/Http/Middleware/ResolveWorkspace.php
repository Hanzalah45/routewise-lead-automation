<?php

namespace App\Http\Middleware;

use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides which workspace this request acts for, from the signed-in user's membership (never from a URL or form field), and
 * runs the rest of the request as that workspace. It must run before route-model binding, so another customer's record id
 * is looked up inside the right scope and answers 404. Signed out, or a member of nothing: no workspace, and the scope
 * matches no rows.
 */
class ResolveWorkspace
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $request->user()?->currentWorkspace();

        return $this->current->runAs($workspace, fn () => $next($request));
    }
}
