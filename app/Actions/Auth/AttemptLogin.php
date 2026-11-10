<?php

namespace App\Actions\Auth;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class AttemptLogin
{
    /** @return bool true when signed in; false when the password was right but a second-step code is still needed (nobody is signed in yet) */
    public function handle(Request $request, string $email, string $password, bool $remember): bool
    {
        if (config('routewise.public_demo')) {
            throw RuleViolation::onField('email', 'Password sign-in is disabled on the public demo. Use "Try the demo".');
        }

        // A limit per account as well as per address: someone spreading guesses over many addresses still cannot try one account without end.
        $key = 'login-account:'.mb_strtolower(trim($email));
        if (RateLimiter::tooManyAttempts($key, 8)) {
            $wait = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
            throw RuleViolation::onField('email', "Too many sign-in attempts for this account. Try again in {$wait} ".($wait === 1 ? 'minute' : 'minutes').', or reset your password.');
        }

        $provider = Auth::getProvider();
        $candidate = $provider->retrieveByCredentials(['email' => $email]);
        if (! $candidate) {
            \Illuminate\Support\Facades\Hash::check($password, '$2y$12$abcdefghijklmnopqrstuuJ3Xo4yK9gQy0vYb0yq1m0o5c8k2m7yW');   // same work as a real check, so timing does not reveal unknown addresses
        }
        if ($candidate?->hasTwoFactor() && $provider->validateCredentials($candidate, ['password' => $password])) {
            $request->session()->regenerate();
            $request->session()->put('two_factor', ['user' => $candidate->getKey(), 'remember' => $remember, 'until' => now()->addMinutes(10)->timestamp, 'failed' => 0]);

            return false;
        }

        // The same answer for an unknown address and a wrong password, so the form cannot be used to list accounts.
        if (! Auth::attempt(['email' => $email, 'password' => $password], $remember)) {
            RateLimiter::hit($key, 900);

            throw RuleViolation::onField('email', 'That email and password do not match. Check both, or reset your password.');
        }
        RateLimiter::clear($key);

        $request->session()->regenerate();
        $user = Auth::user();
        AuditLog::record('auth.login', $user, null, [], $user->currentWorkspace());

        return true;
    }
}
