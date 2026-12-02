<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The super admin area. Everyone else gets 404, so the area is not even announced. Where two-factor is required (every server except a local or
 * test one, unless ROUTEWISE_SUPERADMIN_2FA says otherwise), a super admin without it is sent to switch it on first.
 */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->is_platform_admin, 404);

        if (config('routewise.superadmin_requires_2fa') && ! $user->hasTwoFactor()) {
            return redirect()->route('security.show')->with('error', 'Super admin access needs two-factor sign-in. Switch it on here first.');
        }

        // The operator's screens are written in English only, so dates and relative times are too (whatever language the person chose for the product).
        app()->setLocale('en');
        \Illuminate\Support\Carbon::setLocale('en');

        return $next($request);
    }
}
