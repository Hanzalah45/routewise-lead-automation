<?php

namespace Tests\Feature;

use App\Models\CallIntent;
use App\Models\CallRecord;
use App\Models\Lead;
use App\Models\User;
use App\Services\Calls\ZoomConnection;
use App\Services\Calls\ZoomWebhookVerifier;
use App\Support\CallSettings;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The Zoom Phone dialer inside Routewise: when it is shown, what the page may load, and who a call is credited to. Nothing here talks to Zoom. */
class ZoomDialerTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private const PHONE = '+14155550142';
    private const SECRET = 'zoom-secret-token-abc123XYZ';

    private Lead $lead;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace->forceFill(['timezone' => 'UTC'])->save();
        ZoomConnection::save(self::SECRET, 'ACC123');
        $this->lead = $this->lead();
    }

    private function lead(?string $phone = self::PHONE, string $slug = 'website'): Lead
    {
        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source($slug)->id, 'first_name' => 'Priya', 'last_name' => 'Nair', 'phone' => $phone, 'phone_e164' => $phone,
            'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function dialerOn(bool $on = true): void
    {
        CallSettings::save(false, 30, '', $on);
        Setting::flush();
    }

    private function ringOutbound(string $id, string $to = self::PHONE): void
    {
        $key = Setting::get('zoom.webhook_key');
        $raw = json_encode(['event' => 'phone.caller_ringing', 'event_ts' => 1793325000000 + (++$this->n), 'payload' => ['account_id' => 'ACC123', 'object' => ['call_id' => $id, 'ringing_start_time' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'caller' => ['phone_number' => '+442071234567', 'extension_number' => '1001'], 'callee' => ['phone_number' => $to]]]]);
        $ts = (string) time();
        $this->call('POST', "/api/v1/zoom/webhook/{$key}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_ZM_REQUEST_TIMESTAMP' => $ts,
            'HTTP_X_ZM_SIGNATURE' => (new ZoomWebhookVerifier())->sign(self::SECRET, $ts, $raw)], $raw)->assertOk();
    }

    public function test_the_dialer_is_off_by_default_and_the_page_loads_nothing_from_zoom(): void
    {
        $page = $this->actingAs(User::factory()->agent()->create())->get("/leads/{$this->lead->uuid}")->assertOk();
        $page->assertDontSee('zoom-embeddable-phone-iframe', false)->assertDontSee('Call here');
        $this->assertStringNotContainsString('embeddablephone', $page->getContent());
    }

    public function test_when_it_is_on_a_member_gets_the_dialer_the_call_here_button_and_a_policy_that_allows_only_zoom_s_frame(): void
    {
        $this->dialerOn();
        $page = $this->actingAs(User::factory()->agent()->create())->get("/leads/{$this->lead->uuid}")->assertOk()
            ->assertSee('id="zoom-embeddable-phone-iframe"', false)->assertSee('src="https://applications.zoom.us/integration/phone/embeddablephone/home"', false)
            ->assertSee('Call here')->assertSee('data-dial-number="+14155550142"', false);
        $csp = $page->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-src 'self' https://applications.zoom.us", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp, 'Routewise itself still cannot be framed');
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertMatchesRegularExpression('/<script nonce="[A-Za-z0-9_-]+">\s*\(\(\) => \{\s*const ORIGIN/', $page->getContent(), 'the dialer script carries the page nonce');
        $this->assertStringContainsString("e.origin !== ORIGIN || e.source !== frame.contentWindow", $page->getContent(), 'only Zoom\'s own frame may send messages');
    }

    public function test_it_is_not_offered_to_a_viewer_when_zoom_is_not_connected_or_on_the_sign_in_page(): void
    {
        $this->dialerOn();
        $this->actingAs(User::factory()->viewer()->create())->get("/leads/{$this->lead->uuid}")->assertOk()->assertDontSee('zoom-embeddable-phone-iframe', false)->assertDontSee('Call here');

        ZoomConnection::disconnect();
        Setting::flush();
        $this->actingAs(User::factory()->agent()->create())->get("/leads/{$this->lead->uuid}")->assertDontSee('zoom-embeddable-phone-iframe', false)->assertDontSee('Call here');

        $this->app['auth']->logout();
        $login = $this->get('/login')->assertOk();
        $this->assertStringNotContainsString('applications.zoom.us', (string) $login->headers->get('Content-Security-Policy'), 'signed-out pages do not allow the frame');
    }

    public function test_pressing_call_here_records_who_pressed_it_without_placing_anything(): void
    {
        $agent = User::factory()->agent()->create();
        $this->actingAs($agent)->postJson("/leads/{$this->lead->uuid}/dial")->assertNotFound();   // off
        $this->dialerOn();

        $this->actingAs($agent)->postJson("/leads/{$this->lead->uuid}/dial")->assertOk()->assertExactJson(['number' => '+14155550142']);
        $intent = CallIntent::firstOrFail();
        $this->assertSame([$this->lead->id, $agent->id, '+14155550142'], [$intent->lead_id, $intent->user_id, $intent->number]);
        $this->assertSame(0, CallRecord::count(), 'no call is created by pressing the button');
        $this->assertNull($this->lead->refresh()->first_response_at);

        $this->actingAs(User::factory()->viewer()->create())->postJson("/leads/{$this->lead->uuid}/dial")->assertForbidden();
        $this->actingAs($agent)->postJson('/leads/'.$this->lead(null)->uuid.'/dial')->assertStatus(422);
        $theirs = $this->inWorkspace($this->makeWorkspace(), fn () => $this->lead(self::PHONE, 'other'));
        $this->actingAs($agent)->postJson("/leads/{$theirs->uuid}/dial")->assertNotFound();
        $this->assertSame(1, CallIntent::count());
    }

    public function test_the_call_zoom_reports_a_moment_later_is_credited_to_the_person_who_pressed_the_button(): void
    {
        $this->dialerOn();
        $agent = User::factory()->agent()->create(['name' => 'Alex Agent']);
        $this->actingAs($agent)->postJson("/leads/{$this->lead->uuid}/dial")->assertOk();

        $this->ringOutbound('d-1');
        $call = CallRecord::where('provider_call_id', 'd-1')->firstOrFail();
        $this->assertSame([$this->lead->id, $agent->id], [$call->lead_id, $call->placed_by]);
        $this->actingAs($agent)->get("/leads/{$this->lead->uuid}")->assertSee('Placed from Routewise by Alex Agent');
    }

    public function test_a_call_with_no_recent_press_or_another_lead_or_an_old_press_is_credited_to_nobody(): void
    {
        $this->dialerOn();
        $agent = User::factory()->agent()->create();
        $other = $this->lead('+14155550199');
        CallIntent::create(['lead_id' => $other->id, 'user_id' => $agent->id, 'number' => '+14155550199']);   // a press on a different lead
        $old = CallIntent::create(['lead_id' => $this->lead->id, 'user_id' => $agent->id, 'number' => self::PHONE]);
        $old->forceFill(['created_at' => now()->subMinutes(20)])->save();                                          // too long ago

        $this->ringOutbound('d-2');
        $this->assertNull(CallRecord::where('provider_call_id', 'd-2')->firstOrFail()->placed_by);
        $this->actingAs($agent)->get("/leads/{$this->lead->uuid}")->assertDontSee('Placed from Routewise');
    }

    public function test_the_calls_page_switch_turns_the_dialer_on_and_off(): void
    {
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->put('/call-settings', ['embedded_dialer' => '1', 'callback_minutes' => 30, 'rubric' => 'Be kind | 10'])->assertSessionHas('status');
        Setting::flush();
        $this->assertTrue(CallSettings::embeddedDialer());
        $this->actingAs($manager)->get('/calls')->assertSee('Show the Zoom Phone dialer inside Routewise')->assertSee('Not yet confirmed against a live Zoom account', false);

        $this->actingAs($manager)->put('/call-settings', ['callback_minutes' => 30, 'rubric' => 'Be kind | 10'])->assertSessionHas('status');
        Setting::flush();
        $this->assertFalse(CallSettings::embeddedDialer());
        $this->actingAs(User::factory()->agent()->create())->put('/call-settings', ['embedded_dialer' => '1', 'callback_minutes' => 30, 'rubric' => 'x | 5'])->assertForbidden();
    }
}
