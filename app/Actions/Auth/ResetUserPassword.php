<?php

namespace App\Actions\Auth;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** Reset links expire and work once; every failure reads the same, so the form reveals nothing about accounts. */
class ResetUserPassword
{
    /** @param  array{token:string,email:string,password:string,password_confirmation?:string}  $credentials */
    public function handle(array $credentials): void
    {
        $status = Password::reset($credentials, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
            AuditLog::record('auth.password_reset', $user);
        });

        if ($status !== Password::PasswordReset) {
            throw RuleViolation::onField('email', 'This reset link is invalid or has expired. Request a new one.');
        }
    }
}
