<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** One URL per page: "/pricing/" answers a single permanent redirect to "/pricing" (query kept), so there are no duplicates and no chains. */
class CanonicalUrl
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();
        if ($request->isMethod('GET') && strlen($path) > 1 && str_ends_with($path, '/')) {
            $query = $request->getQueryString();

            return redirect(rtrim($path, '/').($query ? '?'.$query : ''), 301);
        }

        return $next($request);
    }
}
