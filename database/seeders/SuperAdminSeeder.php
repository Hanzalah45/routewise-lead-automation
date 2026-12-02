<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * A super admin sign-in for development: superadmin@admin.com. Its password is public (it is written here), and a super admin
 * can see and suspend every company, so it is made only on a developer's machine and in tests. On a real server use
 * `php artisan routewise:superadmin {email}` for an account with its own strong password.
 *
 *   php artisan db:seed --class=SuperAdminSeeder
 */
class SuperAdminSeeder extends Seeder
{
    public const EMAIL = 'superadmin@admin.com';

    public function run(): void
    {
        if (! app()->environment('local', 'testing') || config('routewise.public_demo')) {
            $this->command?->error('The development super admin is only made on a local machine. On a server use: php artisan routewise:superadmin {email}');

            return;
        }

        $user = User::updateOrCreate(['email' => self::EMAIL], ['name' => 'Super Admin', 'password' => 'password']);
        $user->forceFill(['email_verified_at' => now(), 'is_platform_admin' => true])->save();

        $this->command?->info('Super admin ready: '.self::EMAIL);
    }
}
