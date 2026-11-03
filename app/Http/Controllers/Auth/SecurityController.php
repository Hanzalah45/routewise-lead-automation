<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A person's own sign-in security: the authenticator-app second step and its recovery codes. */
class SecurityController extends Controller
{
    public function show(Request $request, TwoFactor $twoFactor): View
    {
        $user = $request->user();
        $enrolling = ! $user->hasTwoFactor() && filled($user->two_factor_secret);

        return view('account.security', [
            'user' => $user,
            'enrolling' => $enrolling,
            'secret' => $enrolling ? $user->two_factor_secret : null,
            'uri' => $enrolling ? Totp::uri($user->two_factor_secret, $user->email, config('app.name')) : null,
            'left' => $twoFactor->remaining($user),
            'codes' => $request->session()->get('recovery_codes'),
        ]);
    }

    public function begin(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $twoFactor->begin($request->user());

        return redirect()->route('security.show');
    }

    public function confirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $codes = $twoFactor->confirm($request->user(), (string) $request->validate(['code' => ['required', 'string', 'max:20']])['code']);

        return redirect()->route('security.show')->with('recovery_codes', $codes)->with('status', 'Two-factor sign-in is on. Save your recovery codes now: they are shown once.');
    }

    public function regenerate(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $codes = $twoFactor->regenerate($request->user(), (string) $request->validate(['password' => ['required', 'string']])['password']);

        return redirect()->route('security.show')->with('recovery_codes', $codes)->with('status', 'New recovery codes made. The old ones no longer work.');
    }

    public function disable(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string'], 'code' => ['required', 'string', 'max:40']]);
        $twoFactor->disable($request->user(), $data['password'], $data['code']);

        return redirect()->route('security.show')->with('status', 'Two-factor sign-in is off.');
    }
}
