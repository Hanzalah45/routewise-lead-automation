<?php

namespace App\Http\Controllers;

use App\Actions\Auth\AttemptLogin;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request, AttemptLogin $attempt): RedirectResponse
    {
        $signedIn = $attempt->handle($request, $request->validated('email'), $request->validated('password'), $request->boolean('remember'));

        return $signedIn ? redirect()->intended(route('dashboard')) : redirect()->route('two-factor.challenge');
    }

    /** One-click session for the hosted showcase. It is a seeded agent, never an admin. */
    public function demoLogin(Request $request): RedirectResponse
    {
        abort_unless(config('routewise.public_demo'), 404);

        $user = User::where('email', config('routewise.demo_login_email'))->first();
        $workspace = $user?->currentWorkspace();
        abort_unless($user && $workspace && ! $user->isAdmin($workspace), 503, 'The demo is resetting. Try again in a moment.');

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
