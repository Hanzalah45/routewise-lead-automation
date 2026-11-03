<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        if (! $user || ! $twoFactor->check($user, $code)) {
            $failed = $pending['failed'] + 1;
            if ($failed >= self::MAX_WRONG) {
                $request->session()->forget('two_factor');
                AuditLog::record('auth.two_factor_locked', $user, null, [], $user?->currentWorkspace());

                return redirect()->route('login')->withErrors(['email' => 'Too many wrong codes. Enter your password again.']);
            }
            $request->session()->put('two_factor.failed', $failed);

            return back()->withErrors(['code' => 'That code is not right.']);
        }

        $request->session()->forget('two_factor');
        Auth::login($user, (bool) $pending['remember']);
        $request->session()->regenerate();
        AuditLog::record('auth.login', $user, null, ['two_factor' => true], $user->currentWorkspace());

        return redirect()->intended(route('dashboard'));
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
