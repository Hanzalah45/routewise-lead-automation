<?php

namespace App\Http\Middleware;

use App\Site\Seo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser protections on every response, including a nonce-based Content-Security-Policy.
 *  - Scripts: only files served by this app, and inline scripts that carry this response's random nonce. Anything an attacker injects into
 *    a page (stored text, a URL) has no nonce and does not run. JSON-LD blocks are data, not scripts, so the policy leaves them alone.
 *  - Styles may be inline: the pages use a few inline style attributes, so style-src allows 'unsafe-inline' (a known, accepted trade-off).
 *  - Forms may only post to this app, plus the payment provider's hosted pages when one is connected (a redirect after a form post is
 *    checked against form-action by browsers, so checkout would otherwise be blocked).
 * ROUTEWISE_CSP: enforce (default), report (the browser only reports violations in its console) or off.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
        view()->share('cspNonce', $nonce);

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
        $mode = (string) config('routewise.csp', 'enforce');
        if ($mode !== 'off') {
            $response->headers->set($mode === 'report' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', $this->policy($request, $nonce));
        }

        return $response;
    }

    private function policy(Request $request, string $nonce): string
    {
        $dev = is_file(public_path('hot')) ? ' http://localhost:5173 http://127.0.0.1:5173 http://[::1]:5173' : '';   // the Vite dev server, only while it runs
        $forms = "'self'".(config('plans.provider') === 'stripe' ? ' https://checkout.stripe.com https://billing.stripe.com' : '');

        return implode('; ', array_filter([
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'{$dev}",
            "style-src 'self' 'unsafe-inline'{$dev}",
            "img-src 'self' data:",
            "font-src 'self' data:{$dev}",
            "connect-src 'self'".($dev ? ' ws://localhost:5173 ws://127.0.0.1:5173 ws://[::1]:5173'.$dev : ''),
            $request->user() ? "frame-src 'self' https://applications.zoom.us" : null,   // the Zoom Phone dialer, only for signed-in pages
            "form-action {$forms}",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
            $request->isSecure() ? 'upgrade-insecure-requests' : null,
        ]));
    }
}
