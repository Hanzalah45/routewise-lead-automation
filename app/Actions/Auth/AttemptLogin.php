<?php

namespace App\Actions\Auth;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AttemptLogin
{
    public function handle(Request $request, string $email, string $password, bool $remember): void
    {
        if (config('routewise.public_demo')) {
            throw RuleViolation::onField('email', 'Password sign-in is disabled on the public demo. Use "Try the demo".');
        }

        // The same answer for an unknown address and a wrong password, so the form cannot be used to list accounts.
        if (! Auth::attempt(['email' => $email, 'password' => $password], $remember)) {
            throw RuleViolation::onField('email', 'These credentials do not match our records.');
        }

        $request->session()->regenerate();
        $user = Auth::user();
        AuditLog::record('auth.login', $user, null, [], $user->currentWorkspace());
    }
}
