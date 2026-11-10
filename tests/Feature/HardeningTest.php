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

    public function test_after_the_trial_a_workspace_refuses_new_leads_and_a_new_workspace_shares_the_trial(): void
    {
        $this->seedScoring();
        $source = $this->source();
        $this->webhook($source, $this->goodLead())->assertCreated();

        $workspace = app(\App\Support\CurrentWorkspace::class)->get();
        $workspace->forceFill(['plan' => 'trial', 'trial_ends_at' => now()->subDay()])->save();
        $this->webhook($source, $this->goodLead(['email' => 'second@x.example', 'phone' => '+1 415 555 0199']))->assertStatus(402);

        // One free trial per person: a second workspace takes over the first one's end date.
        $user = User::factory()->create();
        $first = app(\App\Services\Onboarding\WorkspaceFactory::class)->create($user, ['name' => 'One', 'country' => 'PK', 'timezone' => 'UTC', 'business_type' => 'agency', 'team_size' => '2-5', 'primary_use_case' => 'lead_routing']);
        $first->forceFill(['trial_ends_at' => now()->addDays(3)])->save();
        $second = app(\App\Services\Onboarding\WorkspaceFactory::class)->create($user->fresh(), ['name' => 'Two', 'country' => 'PK', 'timezone' => 'UTC', 'business_type' => 'agency', 'team_size' => '2-5', 'primary_use_case' => 'lead_routing']);
        $this->assertSame($first->fresh()->trial_ends_at->timestamp, $second->fresh()->trial_ends_at->timestamp);
    }

    public function test_owner_segments_come_from_tick_boxes_and_contacts_can_be_listed_newest_first(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->post('/owners', ['name' => 'Tick Owner', 'email' => 'tick@x.example', 'capacity_per_day' => 5, 'segments_form' => '1', 'segments_list' => ['smb', 'enterprise', 'bogus']])->assertSessionHasNoErrors();
        $this->assertSame('enterprise,smb', \App\Models\Owner::firstWhere('email', 'tick@x.example')->segments);
        $this->post('/owners', ['name' => 'Any Owner', 'email' => 'any@x.example', 'capacity_per_day' => 5, 'segments_form' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(\App\Models\Owner::firstWhere('email', 'any@x.example')->segments);

        \App\Models\Contact::create(['last_name' => 'Zed', 'email' => 'zed@x.example']);
        \App\Models\Contact::create(['last_name' => 'Abe', 'email' => 'abe@x.example']);
        $this->get('/contacts')->assertOk()->assertSeeInOrder(['Abe', 'Zed']);
        $this->get('/contacts?sort=newest')->assertOk()->assertSeeInOrder(['Abe', 'Zed'], false);
        $newest = $this->get('/contacts?sort=newest')->getContent();
        $this->assertLessThan(strpos($newest, 'Zed'), strpos($newest, 'Abe'), 'the contact added last (Abe) comes first');
    }

    public function test_the_dashboard_counts_days_in_the_workspace_time_zone(): void
    {
        $this->seedScoring();
        app(\App\Support\CurrentWorkspace::class)->get()->forceFill(['timezone' => 'Asia/Karachi'])->save();
        \Illuminate\Support\Carbon::setTestNow('2026-11-10 22:00:00');   // 03:00 on the 11th in Karachi
        $this->webhook($this->source(), $this->goodLead())->assertCreated();
        \App\Models\Lead::query()->update(['received_at' => '2026-11-10 21:00:00']);   // 02:00 on the 11th in Karachi

        $response = $this->actingAs(User::factory()->admin()->create())->get('/dashboard')->assertOk();
        $series = collect($response->viewData('series'));
        $this->assertSame(1, $series->last()['total'], 'the lead belongs to the 11th in the workspace zone');
        $this->assertSame('2026-11-11', $series->last()['date']->format('Y-m-d'));
        $this->assertSame(1, $response->viewData('kpis')['received_today']);
        \Illuminate\Support\Carbon::setTestNow();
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
