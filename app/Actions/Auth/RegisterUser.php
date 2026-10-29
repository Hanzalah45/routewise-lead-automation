<?php

namespace App\Actions\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Registered;

/** Creates the account and sends the verification email. Signing in and the redirect are the controller's job. */
class RegisterUser
{
    public function handle(string $name, string $email, string $password): User
    {
        $user = User::create(['name' => trim($name), 'email' => $email, 'password' => $password]);
        event(new Registered($user));
        AuditLog::record('auth.registered', $user);

        return $user;
    }
}
