<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Search boxes and filters send one value each. Someone editing the address bar can send a list (?q[]=x) or a NUL byte instead;
 * both are dropped here so no screen has to defend against them one by one. In an address, only the list of ticked ids for an export is a list.
 */
class CleanQueryInput
{
    /** The only address parameters that may be lists. */
    private const LISTS_IN_ADDRESS = ['ids', 'show'];

    /** Form fields that always carry one value; a list in their place (someone sending `webhook[]=x`) is dropped instead of crashing a screen. */
    private const SINGLE_IN_BODY = ['webhook', 'team', 'email', 'hub_verify_token', 'hub_mode', 'hub_challenge', 'token', 'q', 'outcome', 'area', 'contact', 'lead', 'owner', 'to', 'name'];

    public function handle(Request $request, Closure $next): Response
    {
        $clean = [];
        foreach ($request->query->all() as $key => $value) {
            if (is_array($value) && ! in_array($key, self::LISTS_IN_ADDRESS, true)) {
                continue;
            }
            $clean[$key] = is_string($value) ? str_replace("\0", '', $value) : $value;
        }
        $request->query->replace($clean);

        if (! $request->isJson() && $request->request->count() > 0) {
            $body = [];
            foreach ($request->request->all() as $key => $value) {
                if (is_array($value) && in_array($key, self::SINGLE_IN_BODY, true)) {
                    continue;
                }
                $body[$key] = is_string($value) ? str_replace("\0", '', $value) : $value;
            }
            $request->request->replace($body);
        }

        return $next($request);
    }
}
