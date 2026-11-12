<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Phase 2c: Today says so, to the people who can fix it, when alerts are not really going out. */
class AlertHealthTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-03 10:00:00');
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->admin = User::factory()->admin()->create();
        $this->agent = User::factory()->agent()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lead(): Lead
    {
        $this->webhook($this->source(), $this->goodLead())->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    public function test_an_admin_is_told_on_today_that_email_alerts_are_not_being_sent(): void
    {
        $this->actingAs($this->admin)->get('/today')->assertOk()
            ->assertSee('Alerts are not going out the way you set them.')
            ->assertSee('Email alerts are not being sent')->assertSee('Set up email');
    }

    public function test_a_member_is_not_shown_the_banner_because_it_is_not_theirs_to_fix(): void
    {
        $this->actingAs($this->agent)->get('/today')->assertOk()->assertDontSee('Alerts are not going out the way you set them.');
    }

    public function test_once_email_can_be_sent_and_nothing_failed_the_banner_goes(): void
    {
        config(['mail.default' => 'smtp']);

        $this->actingAs($this->admin)->get('/today')->assertOk()->assertDontSee('Alerts are not going out the way you set them.');
    }

    public function test_failed_alerts_are_counted_with_a_link_to_them(): void
    {
        config(['mail.default' => 'smtp']);
        $this->lead();
        OutboxMessage::query()->limit(2)->update(['status' => 'failed']);

        $this->actingAs($this->admin)->get('/today')->assertOk()->assertSee('2 alerts could not be sent in the last 24 hours.')->assertSee('See what failed');
    }

    public function test_skipped_slack_posts_are_reported_only_while_slack_is_not_connected(): void
    {
        config(['mail.default' => 'smtp']);
        $this->lead();
        OutboxMessage::where('channel', 'slack')->update(['status' => 'skipped']);

        $this->actingAs($this->admin)->get('/today')->assertOk()->assertSee('Slack post')->assertSee('Connect Slack');
    }

    public function test_old_failures_do_not_count(): void
    {
        config(['mail.default' => 'smtp']);
        $this->lead();
        OutboxMessage::query()->update(['status' => 'failed', 'created_at' => now()->subDays(3)]);

        $this->actingAs($this->admin)->get('/today')->assertOk()->assertDontSee('could not be sent');
    }
}
