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
            // The link came to this inbox, so the address is proven. Every other signed-in device is signed out: whoever else held the old password must start again.
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            if (config('session.driver') === 'database') {
                \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            event(new PasswordReset($user));
            AuditLog::record('auth.password_reset', $user);
        });

        if ($status !== Password::PasswordReset) {
            throw RuleViolation::onField('email', 'This reset link is invalid or has expired. Request a new one.');
        }
    }
}
