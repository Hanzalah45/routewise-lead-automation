<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/** "Language" buttons on the website and in the app: remember the choice in a cookie, and on the person's account when signed in. */
class LocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $code = $request->input('locale');
        if (! Locales::isSupported($code)) {
            return back()->with('error', __('That language is not available.'));
        }
        if ($user = $request->user()) {
            $user->forceFill(['locale' => $code])->save();
        }
        Cookie::queue(Cookie::make((string) config('locales.cookie'), $code, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax'));

        // Back to the page the person was on. Only the path and query of the previous address are used, and only when it is on this site's host,
        // so the answer is always a path on this site: never another address, and never "//other.example" (which a browser reads as another site).
        $parts = parse_url(url()->previous()) ?: [];
        $same = strtolower($parts['host'] ?? '') === strtolower($request->getHost());
        $path = '/'.ltrim((string) ($parts['path'] ?? '/'), '/\\');

        return redirect($same ? $path.(isset($parts['query']) ? '?'.$parts['query'] : '') : '/');
    }
}
