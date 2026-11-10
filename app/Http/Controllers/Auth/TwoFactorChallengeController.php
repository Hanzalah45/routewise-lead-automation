<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/** The second step of sign-in. The password was already right; nobody is signed in until a code is too. */
class TwoFactorChallengeController extends Controller
{
    private const MAX_WRONG = 5;

    public function show(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.two-factor') : redirect()->route('login');
    }

    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $pending = $this->pending($request);
        if (! $pending) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in expired. Enter your password again.']);
        }
        $user = User::find($pending['user']);
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:40']])['code'];

        // The count lives with the account (cache), not in the session: many parallel requests, or a fresh session each time, cannot reset it.
        $limitKey = 'two-factor:'.($user?->id ?? 'none');
        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_WRONG)) {
            $request->session()->forget('two_factor');

            return redirect()->route('login')->withErrors(['email' => 'Too many wrong codes. Wait a few minutes, then sign in again.']);
        }

        if (! $user || ! $twoFactor->check($user, $code)) {
            RateLimiter::hit($limitKey, 600);
            $failed = $pending['failed'] + 1;
            if ($failed >= self::MAX_WRONG) {
                $request->session()->forget('two_factor');
                AuditLog::record('auth.two_factor_locked', $user, null, [], $user?->currentWorkspace());

                return redirect()->route('login')->withErrors(['email' => 'Too many wrong codes. Enter your password again.']);
            }
            $request->session()->put('two_factor.failed', $failed);

            return back()->withErrors(['code' => 'That code is not right.']);
        }

        RateLimiter::clear($limitKey);
        $request->session()->forget('two_factor');
        Auth::login($user, (bool) $pending['remember']);
        $request->session()->regenerate();
        AuditLog::record('auth.login', $user, null, ['two_factor' => true], $user->currentWorkspace());

        return redirect()->intended(route('today'));
    }

    /** @return array{user:int,remember:bool,until:int,failed:int}|null */
    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get('two_factor');
        if (! is_array($pending) || ($pending['until'] ?? 0) < now()->timestamp) {
            $request->session()->forget('two_factor');

            return null;
        }

        return $pending;
    }
}
