<?php

namespace App\Actions\Auth;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AttemptLogin
{
    /** @return bool true when signed in; false when the password was right but a second-step code is still needed (nobody is signed in yet) */
    public function handle(Request $request, string $email, string $password, bool $remember): bool
    {
        if (config('routewise.public_demo')) {
            throw RuleViolation::onField('email', 'Password sign-in is disabled on the public demo. Use "Try the demo".');
        }

        $provider = Auth::getProvider();
        $candidate = $provider->retrieveByCredentials(['email' => $email]);
        if ($candidate?->hasTwoFactor() && $provider->validateCredentials($candidate, ['password' => $password])) {
            $request->session()->regenerate();
            $request->session()->put('two_factor', ['user' => $candidate->getKey(), 'remember' => $remember, 'until' => now()->addMinutes(10)->timestamp, 'failed' => 0]);

            return false;
        }

        // The same answer for an unknown address and a wrong password, so the form cannot be used to list accounts.
        if (! Auth::attempt(['email' => $email, 'password' => $password], $remember)) {
            throw RuleViolation::onField('email', 'These credentials do not match our records.');
        }

        $request->session()->regenerate();
        $user = Auth::user();
        AuditLog::record('auth.login', $user, null, [], $user->currentWorkspace());

        return true;
    }
}
