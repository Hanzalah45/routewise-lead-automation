<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Self-service signup. The account must verify its email address before it can use the app. */
class RegisterController extends Controller
{
    public function show(): View
    {
        abort_unless(config('routewise.signup_enabled') && ! config('routewise.public_demo'), 404);

        return view('auth.register');
    }

    public function store(RegisterRequest $request, RegisterUser $register): RedirectResponse
    {
        $user = $register->handle($request->validated('name'), $request->validated('email'), $request->validated('password'));

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }
}
