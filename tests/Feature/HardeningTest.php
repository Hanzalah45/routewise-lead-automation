<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Limits and clean-up that protect the platform from abuse and from growing without end. */
class HardeningTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    public function test_the_prune_command_removes_old_logs_and_keeps_recent_ones(): void
    {
        DB::table('mock_crm_requests')->insert([
            ['method' => 'POST', 'path' => '/contacts', 'status' => 201, 'created_at' => now()->subDays(10)],
            ['method' => 'POST', 'path' => '/deals', 'status' => 201, 'created_at' => now()->subDay()],
        ]);

        $this->artisan('routewise:prune')->assertSuccessful();

        $this->assertSame(1, DB::table('mock_crm_requests')->count());
        $this->assertSame('/deals', DB::table('mock_crm_requests')->value('path'));
    }

    public function test_paid_ai_calls_have_a_daily_ceiling_per_workspace(): void
    {
        foreach (range(1, \App\Support\AiBudget::DAILY) as $i) {
            \App\Support\AiBudget::spend('summaries');
        }

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('reached today');
        \App\Support\AiBudget::spend('summaries');
    }

    public function test_a_workspace_cannot_send_unlimited_invitations_in_a_day(): void
    {
        $admin = User::factory()->admin()->create();
        $workspace = app(\App\Support\CurrentWorkspace::class)->get();
        $key = 'invitations:'.$workspace->id;
        foreach (range(1, 30) as $i) {
            RateLimiter::hit($key, 86400);
        }

        $this->actingAs($admin)->post('/team/invitations', ['email' => 'new@person.example', 'role' => 'member'])->assertSessionHas('error');
        $this->assertSame(0, \App\Models\Invitation::count());
    }
}
