<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chooses the language of the page: a signed-in person's own choice, else the choice remembered in a cookie, else the browser's preferred language
 * (when we offer it), else English. Dates and "5 minutes ago" follow the same language, and the page gets its writing direction.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $code = $this->choose($request);
        app()->setLocale($code);
        Carbon::setLocale(config("locales.supported.{$code}.carbon", 'en'));
        View::share('localeCode', $code);
        View::share('localeDir', Locales::direction($code));

        $response = $next($request);
        $response->headers->set('Content-Language', $code);   // so caches and screen readers know which language this answer is in

        return $response;
    }

    private function choose(Request $request): string
    {
        $own = $request->user()?->locale;
        if (Locales::isSupported($own)) {
            return $own;
        }
        $cookie = $request->cookie((string) config('locales.cookie'));
        if (Locales::isSupported($cookie)) {
            return $cookie;
        }

        return Locales::fromHeader($request->header('Accept-Language')) ?? (string) config('locales.default', 'en');
    }
}
