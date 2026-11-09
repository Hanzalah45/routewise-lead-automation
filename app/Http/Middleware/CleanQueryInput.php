<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Search boxes and filters send one value each. Someone editing the address bar can send a list (?q[]=x) or a NUL byte instead;
 * both are dropped from those boxes here so no screen has to defend against them one by one.
 */
class CleanQueryInput
{
    /** Search and filter boxes. Other keys (a list of ticked ids for an export, for example) may legitimately be lists. */
    private const SINGLE = ['q', 'owner', 'tier', 'source', 'status', 'sla', 'page', 'tab', 'stage', 'sort', 'dir', 'channel', 'direction', 'c', 'lead', 'when'];

    public function handle(Request $request, Closure $next): Response
    {
        $clean = [];
        foreach ($request->query->all() as $key => $value) {
            if (is_array($value) && in_array($key, self::SINGLE, true)) {
                continue;
            }
            $clean[$key] = is_string($value) ? str_replace("\0", '', $value) : $value;
        }
        $request->query->replace($clean);

        return $next($request);
    }
}
