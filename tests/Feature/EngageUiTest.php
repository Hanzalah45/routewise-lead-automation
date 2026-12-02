<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\User;
use App\Services\Engage\SlaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

class EngageUiTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise, \Tests\Support\BindsSentWhatsApp;

    private User $admin;
    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-03 10:00:00');
        $this->seedScoring();
        $this->owner('Sam Turner');
        $this->owner('Dan Cole');
        $this->admin = User::factory()->admin()->create();
        $this->agent = User::factory()->agent()->create(['name' => 'James Webster']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lead(array $override = []): Lead
    {
        $this->webhook($this->source(), $this->goodLead($override))->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    // ------------------------------------------------------------------ the lead page

    public function test_the_lead_page_shows_the_clock_the_qualification_and_the_conversation(): void
    {
        $lead = $this->lead();

        $this->actingAs($this->agent)->get("/leads/{$lead->uuid}")->assertOk()
            ->assertSee('Speed to lead')->assertSee('Fast track')->assertSee('Due in 5 minutes')->assertSee('Mark contacted')
            ->assertSee('Qualification')->assertSee('Rule-based (not AI)')->assertSee('simple keyword check, not AI')->assertSee('shows buying interest')
            ->assertSee('Suggested next step')->assertSee('Call now and offer a demo slot')
            ->assertSee('Conversation')->assertSee('WhatsApp (simulated)')->assertSee('nothing is actually sent')->assertSee('Hi Ellen, thanks for contacting');
    }

    public function test_an_overdue_lead_says_so_and_a_contacted_one_shows_the_response_time(): void
    {
        $lead = $this->lead();
        Carbon::setTestNow(now()->addMinutes(8));
        $this->actingAs($this->agent)->get("/leads/{$lead->uuid}")->assertSee('Overdue by 3 minutes');

        app(SlaService::class)->markContacted($lead->refresh(), 'Sam Turner', 'call');
        $this->actingAs($this->agent)->get("/leads/{$lead->uuid}")->assertSee('8 min')->assertSee('to first contact by Sam Turner')->assertSee('after the deadline')->assertDontSee('Mark contacted');
    }

    public function test_an_agent_records_first_contact_from_the_page(): void
    {
        $lead = $this->lead();
        Carbon::setTestNow(now()->addMinutes(3));

        $this->actingAs($this->agent)->from("/leads/{$lead->uuid}")->post("/leads/{$lead->uuid}/contacted", ['channel' => 'call', 'note' => 'left a voicemail'])
            ->assertRedirect("/leads/{$lead->uuid}")->assertSessionHas('status', 'First contact recorded within the deadline.');

        $lead->refresh();
        $this->assertSame(['met', 'James Webster', 'call'], [$lead->sla_status, $lead->first_response_by, $lead->first_response_channel]);
        $this->assertStringContainsString('left a voicemail', $lead->events->last()->message);

        $this->actingAs($this->agent)->from("/leads/{$lead->uuid}")->post("/leads/{$lead->uuid}/contacted", ['channel' => 'email'])
            ->assertSessionHas('error');
        $this->actingAs($this->agent)->post("/leads/{$lead->uuid}/contacted", ['channel' => 'carrier pigeon'])->assertSessionHasErrors('channel');
    }

    public function test_assigning_an_unassigned_lead_gives_the_new_owner_a_fresh_window(): void
    {
        Owner::query()->update(['active' => false]);
        $lead = $this->lead();
        $this->assertSame('pending', $lead->sla_status, 'a lead nobody has still has a clock');
        $this->assertSame('2026-11-03 10:05:00', $lead->first_response_due_at->format('Y-m-d H:i:s'));
        Owner::query()->update(['active' => true]);
        Carbon::setTestNow('2026-11-03 10:03:00');

        $this->actingAs($this->agent)->post("/leads/{$lead->uuid}/assign", ['owner_id' => Owner::where('name', 'Dan Cole')->value('id')])->assertRedirect();

        $lead->refresh();
        $this->assertSame('pending', $lead->sla_status);
        $this->assertSame('2026-11-03 10:08:00', $lead->first_response_due_at->format('Y-m-d H:i:s'), 'five minutes from the moment it was given to Dan');
    }

    public function test_reassigning_gives_the_new_owner_a_fresh_window(): void
    {
        $lead = $this->lead();
        Carbon::setTestNow(now()->addMinutes(4));
        $other = Owner::where('id', '!=', $lead->owner_id)->value('id');

        $this->actingAs($this->agent)->post("/leads/{$lead->uuid}/assign", ['owner_id' => $other])->assertRedirect();

        $this->assertSame('2026-11-03 10:09:00', $lead->refresh()->first_response_due_at->format('Y-m-d H:i:s'));
    }

    public function test_writing_to_the_lead_records_a_message_and_counts_as_contact(): void
    {
        $this->bindSentWhatsApp();
        $lead = $this->lead();

        $this->actingAs($this->agent)->post("/leads/{$lead->uuid}/message", ['body' => 'Hi Ellen, James here. Free at 3?'])->assertSessionHas('status', 'Message sent.');

        $this->assertSame(['auto', 'manual'], $lead->messages()->pluck('kind')->all());
        $this->assertSame('met', $lead->refresh()->sla_status);
        $this->actingAs($this->agent)->get("/leads/{$lead->uuid}")->assertSee('Hi Ellen, James here. Free at 3?')->assertSee('James Webster');
    }

    public function test_writing_when_whatsapp_is_not_connected_says_it_was_only_recorded_and_does_not_stop_the_clock(): void
    {
        $lead = $this->lead();

        $this->actingAs($this->agent)->post("/leads/{$lead->uuid}/message", ['body' => 'Hi Ellen, James here.'])->assertSessionHas('error', fn ($e) => str_contains($e, 'recorded but not delivered'));

        $this->assertSame('pending', $lead->refresh()->sla_status);
        $this->assertNull($lead->first_response_at);
    }

    public function test_a_lead_without_consent_or_a_phone_cannot_be_messaged(): void
    {
        $lead = $this->lead(['phone' => null]);

        $this->actingAs($this->agent)->post("/leads/{$lead->uuid}/message", ['body' => 'Hello'])->assertSessionHas('error');
        $this->actingAs($this->agent)->post("/leads/{$lead->uuid}/simulate-reply", ['body' => 'Hello'])->assertSessionHas('error');
        $this->assertSame(0, $lead->messages()->count());
        $this->actingAs($this->agent)->get("/leads/{$lead->uuid}")->assertSee('needs consent and a valid phone number');
    }

    public function test_simulating_a_reply_updates_the_qualification_but_only_while_the_channel_is_simulated(): void
    {
        $lead = $this->lead(['email' => 'q@acme.example', 'phone' => '+49 30 5550 1501', 'message' => 'Looking for pricing please.']);

        $this->actingAs($this->agent)->post("/leads/{$lead->uuid}/simulate-reply", ['body' => 'We are 30 people, start next month'])->assertSessionHas('status');
        $this->assertSame(30, $lead->refresh()->ai['team_size']);

        config(['routewise.messaging.driver' => 'cloud']);
        $this->connectWhatsApp();
        $this->actingAs($this->agent)->post("/leads/{$lead->uuid}/simulate-reply", ['body' => 'Fake'])->assertSessionHas('error');
        $this->assertSame(1, $lead->messages()->where('direction', 'in')->count());
    }

    public function test_reading_the_lead_again_works_from_the_page(): void
    {
        $lead = $this->lead();

        $this->actingAs($this->agent)->post("/leads/{$lead->uuid}/requalify")->assertSessionHas('status');

        $this->assertSame(2, $lead->events()->where('type', 'qualified')->count());
    }

    // ------------------------------------------------------------------ lists and dashboard

    public function test_the_lead_list_can_be_filtered_by_response_state(): void
    {
        $waiting = $this->lead(['email' => 'w@x.example', 'phone' => '+49 30 5550 1601', 'name' => 'Walt Waiting']);
        $done = $this->lead(['email' => 'd@x.example', 'phone' => '+49 30 5550 1602', 'name' => 'Dora Done']);
        app(SlaService::class)->markContacted($done, 'Sam', 'call');
        Carbon::setTestNow(now()->addMinutes(6));
        app(SlaService::class)->checkDue();

        $this->actingAs($this->agent)->get('/leads/list?sla=open')->assertSee('Walt Waiting')->assertDontSee('Dora Done')->assertSee('Missed deadline');
        $this->actingAs($this->agent)->get('/leads/list?sla=breached')->assertSee('Walt Waiting')->assertDontSee('Dora Done');
        $this->actingAs($this->agent)->get('/leads/list?sla=fast')->assertSee('Walt Waiting')->assertSee('Dora Done')->assertSee('Fast track');
        $this->assertNotNull($waiting);
    }

    public function test_the_dashboard_has_a_speed_to_lead_strip(): void
    {
        $lead = $this->lead();
        Carbon::setTestNow(now()->addMinutes(2));
        app(SlaService::class)->markContacted($lead, 'Sam', 'call');

        $this->actingAs($this->agent)->get('/dashboard')->assertOk()->assertSee('Speed to lead')->assertSee('Median first contact')->assertSee('2 min')->assertSee('Within deadline')->assertSee('100');
    }

    public function test_the_navigation_links_to_the_new_pages(): void
    {
        $this->actingAs($this->agent)->get('/dashboard')->assertSee('/response-sla', false)->assertSee('/reports/sources', false);
    }

    // ------------------------------------------------------------------ settings

    public function test_only_an_admin_can_change_the_response_rules(): void
    {
        $payload = ['minutes_hot' => 3, 'minutes_warm' => 20, 'minutes_cold' => 120, 'fast_track_minutes' => 2, 'second_level_minutes' => 10, 'manager_email' => 'boss@acme.example',
            'hours_start' => '09:00', 'hours_end' => '17:00', 'hours_timezone' => 'Asia/Karachi', 'hours_days' => [1, 2, 3, 4, 5], 'brand' => 'Acme Sales', 'hours_enabled' => 1, 'auto_reply' => 1];

        $this->actingAs($this->agent)->get('/response-sla')->assertOk()->assertSee('Read-only');
        $this->actingAs($this->agent)->put('/response-sla', $payload)->assertForbidden();

        $this->actingAs($this->admin)->put('/response-sla', $payload)->assertRedirect('/response-sla')->assertSessionHas('status');

        $this->assertSame('3', Setting::get('sla.minutes.hot'));
        $this->assertSame('boss@acme.example', Setting::get('sla.manager_email'));
        $this->actingAs($this->admin)->get('/response-sla')->assertOk()->assertSee('Acme Sales')->assertSee('Asia/Karachi')->assertDontSee('Read-only');

        $lead = $this->lead();
        $this->assertSame('2026-11-03 10:02:00', $lead->first_response_due_at->format('Y-m-d H:i:s'), 'Fast track is now 2 minutes and applies to new leads');
    }

    public function test_the_settings_are_validated(): void
    {
        $base = ['minutes_hot' => 5, 'minutes_warm' => 30, 'minutes_cold' => 240, 'fast_track_minutes' => 5, 'second_level_minutes' => 15, 'manager_email' => 'm@acme.example',
            'hours_start' => '09:00', 'hours_end' => '18:00', 'hours_timezone' => 'UTC', 'brand' => 'Acme'];

        $this->actingAs($this->admin)->put('/response-sla', ['hours_end' => '08:00'] + $base)->assertSessionHasErrors('hours_end');
        $this->actingAs($this->admin)->put('/response-sla', ['minutes_hot' => 0] + $base)->assertSessionHasErrors('minutes_hot');
        $this->actingAs($this->admin)->put('/response-sla', ['hours_timezone' => 'Mars/Olympus'] + $base)->assertSessionHasErrors('hours_timezone');
        $this->actingAs($this->admin)->put('/response-sla', ['manager_email' => 'nope'] + $base)->assertSessionHasErrors('manager_email');
        $this->actingAs($this->admin)->put('/response-sla', ['hours_enabled' => 1] + $base)->assertSessionHasErrors('hours_days');
    }

    // ------------------------------------------------------------------ report

    public function test_the_source_report_shows_quality_signals_per_source(): void
    {
        $this->lead(['email' => 'a@acme.example', 'phone' => '+49 30 5550 1701']);
        $this->webhook($this->source('meta-ads'), $this->goodLead(['email' => 'b@acme.example', 'phone' => '+49 30 5550 1702', 'external_id' => 'm1']))->assertCreated();
        $this->webhook($this->source('meta-ads'), $this->goodLead(['email' => 'c@x.example', 'phone' => '+49 30 5550 1703', 'external_id' => 'm2', 'message' => 'We offer SEO services and cheap backlinks. Click here', 'company' => 'Rank Fast']))->assertCreated();

        $this->actingAs($this->agent)->get('/reports/sources?days=30')->assertOk()
            ->assertSee('Source report')->assertSee('Website')->assertSee('Meta-ads')->assertSee('Buying intent')->assertSee('Spam or duplicate')
            ->assertSee('50%')   // one of the two Meta leads is spam
            ->assertSee('Won and lost deals are not tracked');
        $this->actingAs($this->agent)->get('/reports/sources?days=9999')->assertOk();   // an unknown period falls back
    }

    public function test_all_new_pages_require_a_login(): void
    {
        foreach (['/response-sla', '/reports/sources'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $lead = $this->lead();
        foreach (['contacted', 'requalify', 'message', 'simulate-reply'] as $action) {
            $this->post("/leads/{$lead->uuid}/{$action}")->assertRedirect('/login');
        }
    }
}
