<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Services\Leads\SourceHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Connection watch: a source that broke or went quiet is shown and emailed to admins, once every 3 days, and never when all is well. */
class ConnectionWatchTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private LeadSource $src;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->owner('Ana Agent');
        $this->src = $this->source('site-form');
        $this->src->forceFill(['created_at' => now()->subDays(40)])->save();
    }

    private function leadsAt(int $n, $at): void
    {
        for ($i = 0; $i < $n; $i++) {
            Lead::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'lead_source_id' => $this->src->id, 'first_name' => 'L'.$i, 'email' => uniqid().'@example.test', 'status' => 'routed', 'received_at' => $at, 'score' => 10, 'tier' => 'cold']);
        }
    }

    private function state(): array
    {
        return app(SourceHealth::class)->status($this->src->fresh());
    }

    public function test_a_source_with_recent_leads_is_fine_and_a_new_one_is_just_waiting(): void
    {
        $this->assertSame('waiting', $this->state()['state']);
        $this->assertFalse($this->state()['problem']);

        $this->leadsAt(2, now()->subHours(3));
        $this->assertSame('ok', $this->state()['state']);
        $this->assertStringContainsString('Last lead', $this->state()['text']);
    }

    public function test_a_normally_busy_source_that_goes_quiet_is_flagged_but_a_slow_one_is_not(): void
    {
        $this->leadsAt(12, now()->subDays(10));
        $quiet = $this->state();
        $this->assertSame('quiet', $quiet['state']);
        $this->assertTrue($quiet['problem']);
        $this->assertStringContainsString('usually brings about 3 a week', $quiet['text']);

        Lead::query()->delete();
        $this->leadsAt(3, now()->subDays(10));   // a source that only ever brings a few leads
        $this->assertSame('ok', $this->state()['state']);
    }

    public function test_a_refused_attempt_after_the_last_good_one_means_broken_with_the_reason(): void
    {
        $this->src->forceFill(['last_used_at' => now()->subDay(), 'last_failed_at' => now()->subHour()])->save();
        WebhookDelivery::create(['lead_source_id' => $this->src->id, 'source_slug' => 'site-form', 'outcome' => 'meta_fetch_failed', 'http_status' => 502, 'payload_sha256' => 'x', 'payload_bytes' => 1, 'error' => 'The Facebook connection has expired or was removed. Connect the Page again.']);

        $s = $this->state();

        $this->assertSame('broken', $s['state']);
        $this->assertTrue($s['problem']);
        $this->assertStringContainsString('The Facebook connection has expired', $s['text']);

        $this->src->forceFill(['last_used_at' => now()])->save();   // a good lead arrived after the failure
        $this->assertNotSame('broken', $this->state()['state']);
    }

    public function test_a_wrong_key_or_wrong_website_is_only_a_quiet_notice_that_nobody_is_emailed_about(): void
    {
        WebhookDelivery::create(['lead_source_id' => $this->src->id, 'source_slug' => 'site-form', 'outcome' => 'google_wrong_key', 'http_status' => 401, 'payload_sha256' => 'x', 'payload_bytes' => 1]);
        $s = $this->state();

        $this->assertSame('notice', $s['state']);
        $this->assertFalse($s['problem']);
        $this->assertStringContainsString('1 request was refused', $s['text']);

        User::factory()->owner()->create(['email' => 'boss@example.test']);
        Artisan::call('sources:watch');
        $this->assertSame(0, OutboxMessage::where('recipient', 'boss@example.test')->count());
    }

    public function test_a_paused_source_is_not_a_problem(): void
    {
        $this->src->update(['active' => false]);
        $this->leadsAt(12, now()->subDays(10));

        $this->assertSame('paused', $this->state()['state']);
        $this->assertFalse($this->state()['problem']);
    }

    public function test_the_command_emails_admins_once_every_three_days_and_stays_silent_when_all_is_well(): void
    {
        $admin = User::factory()->owner()->create(['email' => 'boss@example.test']);
        Artisan::call('sources:watch');
        $this->assertSame(0, OutboxMessage::where('recipient', 'boss@example.test')->count(), 'nothing is wrong');

        $this->leadsAt(12, now()->subDays(10));
        Artisan::call('sources:watch');
        Artisan::call('sources:watch');

        $mail = OutboxMessage::where('recipient', 'boss@example.test')->get();
        $this->assertCount(1, $mail, 'one reminder, not one per run');
        $this->assertSame('Lead source needs attention: Site-form', $mail->first()->subject);
        $this->assertStringContainsString('No lead for 10 days', $mail->first()->body);

        $this->travel(4)->days();
        Artisan::call('sources:watch');
        $this->assertSame(2, OutboxMessage::where('recipient', 'boss@example.test')->count(), 'a reminder again after 3 days');
    }

    public function test_the_sources_page_and_today_show_the_problem_to_people_who_manage(): void
    {
        $admin = User::factory()->owner()->create();
        $this->leadsAt(12, now()->subDays(10));

        $this->actingAs($admin)->get('/sources')->assertOk()->assertSee('Connection:')->assertSee('No lead for 10 days');
        $this->actingAs($admin)->get('/today')->assertOk()->assertSee('A lead source needs attention')->assertSee('Open lead sources');

        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->get('/today')->assertOk()->assertDontSee('A lead source needs attention');
    }
}
