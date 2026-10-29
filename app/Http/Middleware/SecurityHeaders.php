<?php

namespace App\Http\Middleware;

use App\Site\Seo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser protections on every response. No Content-Security-Policy yet: pages still use small inline scripts,
 * and a policy that blocks them would break the UI. Moving them out and adding a nonce-based CSP is listed as open work.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        if (! Seo::isPublicRoute($request) || ! Seo::indexable()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');   // private pages, error pages, and any non-production deployment
        }
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
