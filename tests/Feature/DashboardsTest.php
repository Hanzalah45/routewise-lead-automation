<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The three dashboards: the team's (admin), a person's own (agent), and the platform's (super admin). */
class DashboardsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function lead(string $first, array $o = []): Lead
    {
        $email = Str::slug($first).'@bright.example';

        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Stone', 'email' => $email, 'email_normalized' => $email,
            'consent' => true, 'score' => 50, 'tier' => 'hot', 'status' => 'synced', 'received_at' => now()->subDay(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addHour()]);
    }

    public function test_an_admin_sees_the_team_and_can_open_one_persons_figures(): void
    {
        $this->seedScoring();
        $admin = User::factory()->admin()->create();
        $mary = $this->owner('Mary Hill');
        $mark = $this->owner('Mark Lane');
        $this->lead('Zelda', ['owner_id' => $mary->id]);
        $this->lead('Quentin', ['owner_id' => $mark->id, 'first_response_at' => now()->subHours(20), 'sla_status' => 'met']);

        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Enquiries and first replies')->assertSee('Deals by stage')
            ->assertSee('Mary Hill')->assertSee('Mark Lane')->assertSee('100%');

        $this->get('/dashboard?agent='.$mary->id)->assertOk()->assertSee('Mary Hill')->assertSee('Zelda')->assertDontSee('Quentin');
        $this->get('/dashboard?agent=999999')->assertNotFound();
    }

    public function test_an_agent_lands_on_their_own_figures_and_a_limited_one_cannot_open_anothers(): void
    {
        $this->seedScoring();
        $agent = User::factory()->agent()->create();
        $mine = $this->owner('Mary Hill');
        $mine->update(['user_id' => $agent->id]);
        $other = $this->owner('Mark Lane');
        $this->lead('Zelda', ['owner_id' => $mine->id]);
        $this->lead('Quentin', ['owner_id' => $other->id]);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');

        $this->actingAs($agent)->get('/dashboard')->assertOk()->assertSee('My work')->assertSee('Zelda')->assertDontSee('Quentin');
        $this->get('/dashboard?view=overview')->assertOk()->assertDontSee('Mark Lane')->assertDontSee('Quentin')->assertDontSee('Deals by stage');
        $this->get('/dashboard?agent='.$other->id)->assertNotFound();
        $this->get('/dashboard?agent='.$mine->id)->assertOk();
    }

    public function test_the_super_admin_overview_draws_graphs_from_counts_only(): void
    {
        $this->seedScoring();
        $this->lead('Zelda');
        $boss = User::factory()->create();
        $boss->forceFill(['is_platform_admin' => true])->save();

        $this->actingAs($boss)->get('/superadmin')->assertOk()->assertSee('Enquiries across all companies')->assertSee('Busiest companies')
            ->assertSee('Sign-ins')->assertSee('Two-factor on')->assertDontSee('Zelda');
    }
}
