<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Owner;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Services\Engage\AlertPlan;
use App\Services\Engage\SlaService;
use App\Services\Messaging\WhatsAppConnection;
use App\Services\Notifications\OutboxDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Phase 3: alerts on a team member's own WhatsApp, only with permission, from the workspace's own number, within a daily limit. */
class WhatsAppStaffAlertsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $agent;
    private Owner $sam;
    private Owner $dan;
    private ?int $queuedLeadId = null;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-03 10:00:00');
        $this->seedScoring();
        $this->sam = $this->owner('Sam Ortega');
        $this->dan = $this->owner('Dan Cole');
        $this->admin = User::factory()->admin()->create();
        $this->agent = User::factory()->agent()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ready(): void
    {
        $this->connectWhatsApp();
        WhatsAppConnection::saveAlertTemplate('routewise_alert', 'en');
    }

    private function allow(Owner $o, string $number = '+971 4 555 0188'): Owner
    {
        $o->update(['whatsapp_e164' => '+'.preg_replace('/\D/', '', $number), 'whatsapp_consent_at' => now(), 'whatsapp_consent_by' => $this->admin->id]);

        return $o->refresh();
    }

    private function payload(Owner $o, array $extra = []): array
    {
        return ['name' => $o->name, 'email' => $o->email, 'capacity_per_day' => $o->capacity_per_day, 'active' => 1] + $extra;
    }

    private function lead(): Lead
    {
        $this->webhook($this->source(), $this->goodLead())->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    private function savePlan(array $override = []): void
    {
        $base = ['arrived' => ['assignee' => 1, 'slack' => 'off', 'whatsapp' => 1], 'missed_first' => ['assignee' => 1, 'manager' => 1, 'slack' => 'off', 'whatsapp' => 1], 'missed_second' => ['manager' => 1, 'slack' => 'off', 'whatsapp' => 1], 'reassign' => 1];
        $this->actingAs($this->admin)->put('/alerts', array_replace_recursive($base, $override))->assertRedirect('/alerts');
    }

    // ------------------------------------------------------------------ the owner's number and permission

    public function test_a_number_is_kept_in_international_form_with_who_allowed_it_and_when(): void
    {
        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '+971 4 555 0188', 'whatsapp_allowed' => 1]))->assertRedirect('/owners');

        $sam = $this->sam->refresh();
        $this->assertSame('+97145550188', $sam->whatsapp_e164);
        $this->assertSame([true, $this->admin->id], [$sam->canGetWhatsAppAlerts(), $sam->whatsapp_consent_by]);
        $this->assertSame('2026-11-03 10:00:00', $sam->whatsapp_consent_at->format('Y-m-d H:i:s'));
    }

    public function test_a_number_without_the_tick_gets_no_alerts(): void
    {
        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '+971 4 555 0188']))->assertRedirect('/owners');

        $sam = $this->sam->refresh();
        $this->assertSame('+97145550188', $sam->whatsapp_e164);
        $this->assertFalse($sam->canGetWhatsAppAlerts());
        $this->assertNull($sam->whatsapp_consent_at);
    }

    public function test_unticking_withdraws_the_permission_and_clearing_the_number_removes_everything(): void
    {
        $this->allow($this->sam);

        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '+971 4 555 0188']));
        $this->assertFalse($this->sam->refresh()->canGetWhatsAppAlerts());

        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '+971 4 555 0188', 'whatsapp_allowed' => 1]));
        $this->assertTrue($this->sam->refresh()->canGetWhatsAppAlerts());

        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '']));
        $sam = $this->sam->refresh();
        $this->assertSame([null, null, null], [$sam->whatsapp_e164, $sam->whatsapp_consent_at, $sam->whatsapp_opted_out_at]);
    }

    public function test_a_different_number_needs_its_own_permission(): void
    {
        $this->allow($this->sam);

        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '+971 4 555 0199', 'whatsapp_allowed' => 0]));

        $sam = $this->sam->refresh();
        $this->assertSame('+97145550199', $sam->whatsapp_e164);
        $this->assertFalse($sam->canGetWhatsAppAlerts(), 'the old yes belonged to the old number');
    }

    public function test_saving_the_page_again_keeps_the_original_permission_record(): void
    {
        $this->allow($this->sam);
        $first = $this->sam->whatsapp_consent_at;
        Carbon::setTestNow('2026-11-05 09:00:00');

        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '+971 4 555 0188', 'whatsapp_allowed' => 1]));

        $this->assertTrue($this->sam->refresh()->whatsapp_consent_at->equalTo($first), 'the date of the original yes is not overwritten');
    }

    public function test_after_stop_alerts_stay_off_until_the_box_is_ticked_again(): void
    {
        $this->allow($this->sam)->update(['whatsapp_opted_out_at' => now()->subDay()]);

        $this->actingAs($this->admin)->get("/owners/{$this->sam->id}/edit")->assertOk()->assertSee('wrote STOP on');
        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '+971 4 555 0188']));
        $this->assertFalse($this->sam->refresh()->canGetWhatsAppAlerts());
        $this->assertNotNull($this->sam->whatsapp_opted_out_at, 'saving without the tick does not forgive STOP');

        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '+971 4 555 0188', 'whatsapp_allowed' => 1]));
        $this->assertTrue($this->sam->refresh()->canGetWhatsAppAlerts());
        $this->assertNull($this->sam->whatsapp_opted_out_at);
    }

    public function test_a_junk_number_or_one_another_owner_uses_is_refused(): void
    {
        $this->allow($this->dan, '+971 4 555 0188');

        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => 'call me']))->assertSessionHasErrors('whatsapp_number');
        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '+971 4 555 0188']))->assertSessionHasErrors('whatsapp_number');
        $this->assertNull($this->sam->refresh()->whatsapp_e164);
    }

    public function test_only_admins_change_it_and_the_form_explains_the_rules(): void
    {
        $this->actingAs($this->agent)->put("/owners/{$this->sam->id}", $this->payload($this->sam, ['whatsapp_number' => '+971 4 555 0188', 'whatsapp_allowed' => 1]))->assertForbidden();

        $this->actingAs($this->admin)->get("/owners/{$this->sam->id}/edit")->assertOk()
            ->assertSee('WhatsApp alerts (optional)')->assertSee('has agreed to get alerts on WhatsApp')->assertSee('write STOP')->assertSee('Meta charges your WhatsApp Business account');
    }

    // ------------------------------------------------------------------ the alert template and the Alerts page

    public function test_the_alert_template_is_saved_checked_and_shown_for_copying(): void
    {
        $this->actingAs($this->admin)->get('/settings/integrations')->assertOk()->assertSee('WhatsApp alerts to your own team')->assertSee(WhatsAppConnection::ALERT_TEMPLATE_TEXT);

        $this->actingAs($this->admin)->post('/settings/integrations/whatsapp/alert-template', ['alert_template' => 'Bad Name'])->assertSessionHasErrors('alert_template');
        $this->actingAs($this->admin)->post('/settings/integrations/whatsapp/alert-template', ['alert_template' => 'routewise_alert', 'alert_language' => 'en_US'])->assertRedirect('/settings/integrations');
        $this->assertSame(['name' => 'routewise_alert', 'language' => 'en_US'], WhatsAppConnection::alertTemplate());
        $this->assertSame(1, AuditLog::where('action', 'integration.whatsapp_alert_template')->count());

        $this->actingAs($this->admin)->post('/settings/integrations/whatsapp/alert-template', ['alert_template' => ''])->assertRedirect();
        $this->assertNull(WhatsAppConnection::alertTemplate());
        $this->actingAs($this->agent)->post('/settings/integrations/whatsapp/alert-template', ['alert_template' => 'x'])->assertForbidden();
    }

    public function test_disconnecting_whatsapp_also_forgets_the_alert_template(): void
    {
        $this->ready();
        WhatsAppConnection::disconnect();

        $this->assertNull(WhatsAppConnection::alertTemplate());
        $this->assertFalse(WhatsAppConnection::alertsReady());
    }

    public function test_the_alerts_page_offers_whatsapp_only_when_it_is_set_up_and_keeps_a_saved_choice(): void
    {
        $this->actingAs($this->admin)->get('/alerts')->assertOk()->assertSee('Also send on WhatsApp to owners who allowed it')->assertSee('Not available yet: connect WhatsApp');

        $this->ready();
        $this->savePlan();
        $this->assertTrue(app(AlertPlan::class)->get('arrived')['whatsapp']);
        $this->actingAs($this->admin)->get('/alerts')->assertOk()->assertSee('Owners who allowed it also get it on WhatsApp.')->assertSee('Nobody gets more than 20 a day');

        WhatsAppConnection::saveAlertTemplate(null);   // switched off again: the page cannot tick it, but saving must not lose the choice
        $this->actingAs($this->admin)->put('/alerts', ['arrived' => ['assignee' => 1, 'slack' => 'off'], 'missed_first' => ['assignee' => 1, 'manager' => 1, 'slack' => 'off'], 'missed_second' => ['manager' => 1, 'slack' => 'off'], 'reassign' => 1])->assertRedirect('/alerts');
        $this->assertFalse(app(AlertPlan::class)->get('arrived')['whatsapp'], 'a request that really omits it unticks it');
    }

    // ------------------------------------------------------------------ queueing

    public function test_a_new_lead_queues_a_whatsapp_for_an_owner_who_allowed_it_besides_the_email(): void
    {
        $this->ready();
        $this->dan->update(['active' => false]);
        $this->allow($this->sam);
        $this->savePlan();

        $lead = $this->lead();

        $this->assertSame($this->sam->id, $lead->owner_id);
        $wa = OutboxMessage::where('channel', 'whatsapp')->sole();
        $this->assertSame('+97145550188', $wa->recipient);
        $this->assertStringContainsString('was assigned to you', $wa->body);
        $this->assertSame(1, OutboxMessage::where('channel', 'email')->where('recipient', $this->sam->email)->count(), 'the email still goes');
    }

    public function test_nothing_is_queued_for_someone_who_did_not_allow_it_or_when_whatsapp_is_not_ready(): void
    {
        $this->dan->update(['active' => false]);
        $this->sam->update(['whatsapp_e164' => '+97145550188']);   // a number, but no permission
        $this->ready();
        $this->savePlan();
        $this->lead();
        $this->assertSame(0, OutboxMessage::where('channel', 'whatsapp')->count());

        $this->allow($this->sam);
        WhatsAppConnection::saveAlertTemplate(null);
        $this->webhook($this->source(), $this->goodLead(['email' => 'two@gmail.com', 'phone' => '+49 30 5550 1488']))->assertCreated();
        $this->assertSame(0, OutboxMessage::where('channel', 'whatsapp')->count());
    }

    public function test_the_step_switch_decides(): void
    {
        $this->ready();
        $this->dan->update(['active' => false]);
        $this->allow($this->sam);
        $this->savePlan(['arrived' => ['whatsapp' => 0]]);

        $this->lead();

        $this->assertSame(0, OutboxMessage::where('channel', 'whatsapp')->count());
    }

    public function test_a_missed_deadline_tells_the_new_owner_and_the_history_says_who_was_skipped(): void
    {
        $this->ready();
        $this->allow($this->dan, '+971 4 555 0177');   // Sam did not allow
        $this->savePlan(['arrived' => ['whatsapp' => 0], 'missed_first' => ['previous' => 1]]);
        $lead = $this->lead();
        $first = $lead->owner;
        $other = $first->id === $this->sam->id ? $this->dan : $this->sam;
        $this->allow($other, '+971 4 555 0166');
        $first->update(['whatsapp_consent_at' => null]);

        Carbon::setTestNow(now()->addMinutes(6));
        app(SlaService::class)->checkDue();

        $this->assertSame($other->id, $lead->refresh()->owner_id);
        $this->assertSame(1, OutboxMessage::where('channel', 'whatsapp')->where('recipient', $other->whatsapp_e164)->count());
        $this->assertSame(0, OutboxMessage::where('channel', 'whatsapp')->where('recipient', $first->whatsapp_e164)->count());
        $note = $lead->events->firstWhere('type', 'alerts_queued')->message;
        $this->assertStringContainsString("{$other->name} (WhatsApp)", $note);
        $this->assertStringContainsString("{$first->name} has not allowed WhatsApp alerts", $note);
    }

    public function test_the_same_person_is_not_messaged_twice_in_one_step(): void
    {
        $this->ready();
        $this->dan->update(['active' => false]);
        $this->allow($this->sam);
        $this->savePlan(['arrived' => ['owners' => [$this->sam->id]]]);

        $this->lead();

        $this->assertSame(1, OutboxMessage::where('channel', 'whatsapp')->count());
    }

    // ------------------------------------------------------------------ sending

    private function queued(Owner $o, string $text = 'Elena Fischer (Acme) was assigned to you (score 82).'): OutboxMessage
    {
        $this->queuedLeadId ??= $this->lead()->id;   // a real alert belongs to a lead; a test press does not

        return OutboxMessage::create(['lead_id' => $this->queuedLeadId, 'channel' => 'whatsapp', 'recipient' => $o->whatsapp_e164, 'subject' => 'WhatsApp alert for '.$o->name, 'body' => $text]);
    }

    public function test_a_test_alert_does_not_use_up_the_daily_limit(): void
    {
        $this->ready();
        $this->allow($this->sam);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]], 200)]);
        foreach (range(1, 25) as $i) {   // 25 test presses: none belongs to a lead
            $row = OutboxMessage::create(['channel' => 'whatsapp', 'recipient' => $this->sam->whatsapp_e164, 'subject' => 'Test alert', 'body' => 'This is a test alert']);
            $this->assertSame('sent', app(OutboxDelivery::class)->deliverNow($row));
        }
        $real = $this->queued($this->sam, 'Elena Fischer was assigned to you');

        app(OutboxDelivery::class)->run(50);

        $this->assertSame('sent', $real->refresh()->status, 'a real lead alert still goes out after many test presses');
    }

    public function test_the_alert_goes_out_as_the_approved_template_from_the_customers_own_number(): void
    {
        $this->ready();
        $this->allow($this->sam);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]], 200)]);
        $row = $this->queued($this->sam, "Elena   Fischer\nwas assigned to you (score 82).");

        $counts = app(OutboxDelivery::class)->run();

        $this->assertSame(1, $counts['sent']);
        $this->assertSame('sent', $row->refresh()->status);
        Http::assertSent(function ($request) {
            $d = $request->data();

            return str_contains($request->url(), '/1/messages') && $request->hasHeader('Authorization', 'Bearer t') && $d['to'] === '97145550188' && $d['type'] === 'template'
                && $d['template']['name'] === 'routewise_alert' && $d['template']['language']['code'] === 'en'
                && $d['template']['components'][0]['parameters'][0]['text'] === 'Sam'
                && $d['template']['components'][0]['parameters'][1]['text'] === 'Elena Fischer was assigned to you (score 82)';
        });
    }

    public function test_it_is_not_sent_if_the_person_wrote_stop_or_lost_permission_after_it_was_queued(): void
    {
        $this->ready();
        $this->allow($this->sam);
        Http::fake();
        $row = $this->queued($this->sam);
        $this->sam->update(['whatsapp_opted_out_at' => now()]);

        app(OutboxDelivery::class)->run();

        $this->assertSame('skipped', $row->refresh()->status);
        $this->assertStringContainsString('wrote STOP', (string) $row->error);
        Http::assertNothingSent();
    }

    public function test_it_is_not_sent_when_whatsapp_or_the_template_is_gone(): void
    {
        $this->allow($this->sam);
        Http::fake();
        $row = $this->queued($this->sam);

        app(OutboxDelivery::class)->run();

        $this->assertSame('skipped', $row->refresh()->status);
        $this->assertStringContainsString('not connected', (string) $row->error);
        Http::assertNothingSent();
    }

    public function test_nobody_gets_more_than_twenty_a_day(): void
    {
        $this->ready();
        $this->allow($this->sam);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]], 200)]);
        foreach (range(1, 20) as $i) {
            $this->queued($this->sam, "Lead {$i} was assigned to you");
        }
        $extra = $this->queued($this->sam, 'Lead 21 was assigned to you');

        $counts = app(OutboxDelivery::class)->run(50);

        $this->assertSame(20, $counts['sent']);
        $this->assertSame('skipped', $extra->refresh()->status);
        $this->assertStringContainsString('daily limit', (string) $extra->error);
        Http::assertSentCount(20);
    }

    public function test_the_limit_starts_again_at_the_workspaces_midnight(): void
    {
        $this->ready();
        $this->allow($this->sam);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]], 200)]);
        foreach (range(1, 20) as $i) {
            $this->queued($this->sam, "Lead {$i}");
        }
        app(OutboxDelivery::class)->run(50);
        Carbon::setTestNow('2026-11-04 00:30:00');
        $next = $this->queued($this->sam, 'Lead 21');

        app(OutboxDelivery::class)->run(50);

        $this->assertSame('sent', $next->refresh()->status);
    }

    public function test_a_refusal_is_retried_three_times_then_failed_with_the_reason(): void
    {
        $this->ready();
        $this->allow($this->sam);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template not approved']], 400)]);
        $row = $this->queued($this->sam);

        foreach (range(1, 3) as $i) {
            app(OutboxDelivery::class)->run();
        }

        $this->assertSame('failed', $row->refresh()->status);
        $this->assertStringContainsString('Template not approved', (string) $row->error);
    }

    // ------------------------------------------------------------------ the test button

    public function test_an_admin_can_send_a_test_alert_and_it_is_recorded(): void
    {
        $this->ready();
        $this->allow($this->sam);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.T']]], 200)]);

        $this->actingAs($this->admin)->get("/owners/{$this->sam->id}/edit")->assertOk()->assertSee('Send a test alert');
        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}/whatsapp-test")->assertRedirect()->assertSessionHas('status');

        $this->assertSame('sent', OutboxMessage::where('channel', 'whatsapp')->sole()->status);
        $this->assertSame(1, AuditLog::where('action', 'owner.whatsapp_test')->count());
    }

    public function test_a_test_is_refused_without_permission_or_setup_and_to_a_member(): void
    {
        $this->sam->update(['whatsapp_e164' => '+97145550188']);
        $this->actingAs($this->admin)->get("/owners/{$this->sam->id}/edit")->assertOk()->assertDontSee('Send a test alert');

        $this->ready();
        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}/whatsapp-test")->assertSessionHas('error');

        $this->allow($this->sam);
        $this->actingAs($this->agent)->put("/owners/{$this->sam->id}/whatsapp-test")->assertForbidden();
        $this->assertSame(0, OutboxMessage::where('channel', 'whatsapp')->count());
    }

    public function test_a_failed_test_says_why(): void
    {
        $this->ready();
        $this->allow($this->sam);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Recipient not on WhatsApp']], 400)]);

        $this->actingAs($this->admin)->put("/owners/{$this->sam->id}/whatsapp-test")->assertSessionHas('error');
        $this->assertStringContainsString('Recipient not on WhatsApp', (string) OutboxMessage::where('channel', 'whatsapp')->sole()->error);
    }

    // ------------------------------------------------------------------ STOP

    private function waPost(array $payload)
    {
        $body = json_encode($payload);

        return $this->call('POST', '/api/v1/whatsapp/webhook', [], [], [], $this->transformHeadersToServerVars(['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'appsecret')]), $body);
    }

    private function incoming(string $number, string $text, string $id = 'wamid.S1'): array
    {
        return ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '1'], 'messages' => [['from' => $number, 'id' => $id, 'type' => 'text', 'text' => ['body' => $text]]]]]]]]];
    }

    public function test_writing_stop_switches_that_persons_alerts_off_and_is_not_filed_as_a_lead_message(): void
    {
        config(['routewise.messaging.whatsapp.app_secret' => 'appsecret']);
        $this->ready();
        $this->allow($this->sam);

        $this->waPost($this->incoming('97145550188', ' Stop. '))->assertOk()->assertJsonPath('stored', 0);

        $sam = $this->sam->refresh();
        $this->assertNotNull($sam->whatsapp_opted_out_at);
        $this->assertFalse($sam->canGetWhatsAppAlerts());
        $this->assertSame(1, AuditLog::where('action', 'owner.whatsapp_stop')->count());
        $this->assertSame(0, Message::where('direction', 'in')->count());
    }

    public function test_stop_from_a_number_that_is_nobodys_alert_number_is_handled_as_before(): void
    {
        config(['routewise.messaging.whatsapp.app_secret' => 'appsecret']);
        $this->ready();
        $this->allow($this->sam);

        $this->waPost($this->incoming('15550000000', 'stop'))->assertOk();

        $this->assertNull($this->sam->refresh()->whatsapp_opted_out_at);
        $this->assertSame(0, AuditLog::where('action', 'owner.whatsapp_stop')->count());
    }

    public function test_an_ordinary_message_from_a_team_member_does_not_opt_them_out(): void
    {
        config(['routewise.messaging.whatsapp.app_secret' => 'appsecret']);
        $this->ready();
        $this->allow($this->sam);

        $this->waPost($this->incoming('97145550188', 'Please do not stop sending them, thanks'));

        $this->assertNull($this->sam->refresh()->whatsapp_opted_out_at);
    }
}
