<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The development super admin has a public password, so it exists on a developer's machine and nowhere else. */
class SuperAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_makes_a_super_admin_who_signs_in_straight_to_the_dashboard(): void
    {
        $this->seed(SuperAdminSeeder::class);
        $this->seed(SuperAdminSeeder::class);   // running it again changes nothing

        $user = User::where('email', SuperAdminSeeder::EMAIL)->sole();
        $this->assertTrue($user->is_platform_admin);
        $this->assertNotNull($user->email_verified_at);

        $this->post('/login', ['email' => SuperAdminSeeder::EMAIL, 'password' => 'password'])->assertRedirect(route('today'));
        $this->assertAuthenticatedAs($user);
        // They run no company of their own, so the app sends them to their dashboard, not to "create a workspace".
        $this->get('/today')->assertRedirect(route('superadmin.overview'));
        $this->get('/superadmin')->assertOk()->assertDontSee('Back to the app');
    }

    public function test_it_refuses_on_a_real_server_and_on_the_public_demo(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        (new SuperAdminSeeder)->run();
        $this->app->detectEnvironment(fn () => 'testing');

        config(['routewise.public_demo' => true]);
        (new SuperAdminSeeder)->run();

        $this->assertDatabaseMissing('users', ['email' => SuperAdminSeeder::EMAIL]);
    }
}
