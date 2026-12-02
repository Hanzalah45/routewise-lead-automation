<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CallRecord;
use App\Models\Lead;
use App\Models\ProviderEvent;
use App\Models\Setting;
use App\Models\User;
use App\Services\Calls\ZoomConnection;
use App\Services\Calls\ZoomWebhookVerifier;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Zoom Phone call events: signed delivery, call records, matching to leads, the timeline, review, and what is never assumed. */
class ZoomCallsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private const SECRET = 'zoom-secret-token-abc123XYZ';
    private const LEAD_PHONE = '+14155550142';

    private string $key;
    private Lead $lead;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace->forceFill(['timezone' => 'UTC'])->save();
        $this->key = ZoomConnection::save(self::SECRET, 'ACC123');
        $this->lead = $this->lead('Emma', 'Anderson', self::LEAD_PHONE);
    }

    private function lead(string $first, string $last, ?string $phone, string $status = 'synced'): Lead
    {
        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => $last, 'phone' => $phone, 'phone_e164' => $phone,
            'score' => 50, 'tier' => 'warm', 'status' => $status, 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function event(string $event, array $object): array
    {
        return ['event' => $event, 'event_ts' => 1793325000000 + (++$this->n), 'payload' => ['account_id' => 'ACC123', 'object' => $object]];
    }

    private function deliver(array $body, ?string $secret = null, ?string $key = null, ?int $timestamp = null): \Illuminate\Testing\TestResponse
    {
        $raw = json_encode($body);
        $ts = (string) ($timestamp ?? time());
        $sig = (new ZoomWebhookVerifier())->sign($secret ?? self::SECRET, $ts, $raw);

        return $this->call('POST', '/api/v1/zoom/webhook/'.($key ?? $this->key), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_ZM_REQUEST_TIMESTAMP' => $ts, 'HTTP_X_ZM_SIGNATURE' => $sig], $raw);
    }

    /** The events of one outbound call that was answered, in the order Zoom sends them. @return list<array<string,mixed>> */
    private function outboundCallEvents(string $callId, string $to): array
    {
        return [
            $this->event('phone.caller_ringing', ['call_id' => $callId, 'ringing_start_time' => '2026-10-30T09:00:00Z', 'caller' => ['phone_number' => '+442071234567', 'extension_number' => '1001'], 'callee' => ['phone_number' => $to]]),
            $this->event('phone.callee_answered', ['call_id' => $callId, 'ringing_start_time' => '2026-10-30T09:00:00Z', 'answer_start_time' => '2026-10-30T09:00:08Z', 'caller' => ['phone_number' => '+442071234567'], 'callee' => ['phone_number' => $to]]),
            $this->event('phone.caller_ended', ['call_id' => $callId, 'call_end_time' => '2026-10-30T09:03:18Z', 'caller' => ['phone_number' => '+442071234567'], 'callee' => ['phone_number' => $to]]),
            $this->event('phone.caller_call_element_completed', ['call_elements' => [['call_element_id' => 'el-'.$callId, 'call_id' => $callId, 'start_time' => '2026-10-30T09:00:00Z', 'answer_time' => '2026-10-30T09:00:08Z',
                'end_time' => '2026-10-30T09:03:18Z', 'direction' => 'outbound', 'result' => 'Call connected', 'talk_time' => 190, 'recording_id' => 'rec-'.$callId, 'caller_did_number' => '+442071234567', 'callee_did_number' => $to]]]),
            $this->event('phone.recording_completed', ['recordings' => [['id' => 'rec-'.$callId, 'call_id' => $callId, 'call_element_id' => 'el-'.$callId, 'direction' => 'outbound', 'date_time' => '2026-10-30T09:00:00Z', 'duration' => 190, 'caller_number' => '+442071234567', 'callee_number' => $to]]]),
        ];
    }

    private function answeredOutboundCall(string $callId = 'call-1', string $to = self::LEAD_PHONE): void
    {
        foreach ($this->outboundCallEvents($callId, $to) as $event) {
            $this->deliver($event)->assertOk();
        }
    }

    // ------------------------------------------------------------------ verification

    public function test_a_callee_ringing_event_is_stored_like_a_caller_ringing_one(): void
    {
        $this->deliver($this->event('phone.callee_ringing', ['call_id' => 'ring-1', 'ringing_start_time' => '2026-10-30T09:00:00Z', 'caller' => ['phone_number' => '+442071234567', 'extension_number' => '1001'], 'callee' => ['phone_number' => self::LEAD_PHONE]]))->assertOk();

        $call = CallRecord::where('provider_call_id', 'ring-1')->firstOrFail();
        $this->assertSame('2026-10-30 09:00:00', $call->started_at->utc()->format('Y-m-d H:i:s'));
    }
    public function test_the_signature_follows_zoom_s_documented_scheme(): void
    {
        $v = new ZoomWebhookVerifier();
        $body = '{"event":"phone.callee_missed"}';
        $sig = 'v0='.hash_hmac('sha256', "v0:1793325000:{$body}", self::SECRET);
        $this->assertSame($sig, $v->sign(self::SECRET, '1793325000', $body));
        $this->assertSame('ok', $v->verify(self::SECRET, '1793325000', $sig, $body, 1793325100));
        $this->assertSame('mismatch', $v->verify(self::SECRET, '1793325000', $sig, $body.' ', 1793325100), 'a changed body');
        $this->assertSame('mismatch', $v->verify('another-secret-value', '1793325000', $sig, $body, 1793325100), 'another secret');
        $this->assertSame('expired', $v->verify(self::SECRET, '1793325000', $sig, $body, 1793325000 + 301), 'replayed later');
        $this->assertSame('expired', $v->verify(self::SECRET, '1793325000', $sig, $body, 1793325000 - 301), 'from the future');
        $this->assertSame('missing', $v->verify(self::SECRET, null, $sig, $body));
        $this->assertSame('missing', $v->verify(self::SECRET, '1793325000', '', $body));
        $this->assertSame(['plainToken' => 'abc12345', 'encryptedToken' => hash_hmac('sha256', 'abc12345', self::SECRET)], $v->challenge(self::SECRET, 'abc12345'));
    }

    public function test_zoom_s_endpoint_validation_is_answered_with_the_documented_reply(): void
    {
        $response = $this->postJson("/api/v1/zoom/webhook/{$this->key}", ['event' => 'endpoint.url_validation', 'payload' => ['plainToken' => 'Qw3rtyPlain_Token-77'], 'event_ts' => 1]);
        $response->assertOk()->assertExactJson(['plainToken' => 'Qw3rtyPlain_Token-77', 'encryptedToken' => hash_hmac('sha256', 'Qw3rtyPlain_Token-77', self::SECRET)]);
    }

    public function test_the_validation_reply_cannot_be_used_to_forge_a_signature(): void
    {
        // The reply is an HMAC of a value the caller picks. A signed string as that value would hand out a valid signature, so it is refused.
        $forged = 'v0:'.time().':{"event":"phone.callee_missed"}';
        $this->postJson("/api/v1/zoom/webhook/{$this->key}", ['event' => 'endpoint.url_validation', 'payload' => ['plainToken' => $forged]])->assertStatus(400)->assertJsonMissing(['encryptedToken']);
        $this->postJson("/api/v1/zoom/webhook/{$this->key}", ['event' => 'endpoint.url_validation', 'payload' => ['plainToken' => 'short']])->assertStatus(400);
    }

    public function test_an_unknown_key_a_bad_signature_a_stale_one_and_the_wrong_account_are_refused_and_nothing_is_recorded(): void
    {
        $body = $this->event('phone.callee_missed', ['call_id' => 'x1', 'caller' => ['phone_number' => self::LEAD_PHONE], 'callee' => ['phone_number' => '+442071234567']]);
        $this->deliver($body, null, 'nosuchkey')->assertNotFound();
        $this->deliver($body, 'wrong-secret-value-123')->assertStatus(401)->assertJsonPath('reason', 'mismatch');
        $this->deliver($body, null, null, time() - 3600)->assertStatus(401)->assertJsonPath('reason', 'expired');
        $this->postJson("/api/v1/zoom/webhook/{$this->key}", $body)->assertStatus(401)->assertJsonPath('reason', 'missing');
        $body['payload']['account_id'] = 'SOMEONE_ELSE';
        $this->deliver($body)->assertStatus(403);

        $this->assertSame(0, CallRecord::count());
        $this->assertSame(0, ProviderEvent::count());
    }

    public function test_one_workspace_s_key_and_secret_cannot_deliver_into_another(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $theirKey = $this->inWorkspace($other, fn () => ZoomConnection::save('their-own-secret-token-999', null));
        $body = $this->event('phone.callee_missed', ['call_id' => 'x2', 'caller' => ['phone_number' => self::LEAD_PHONE], 'callee' => ['phone_number' => '+442071234567']]);

        $this->deliver($body, self::SECRET, $theirKey)->assertStatus(401);
        $this->deliver($body, 'their-own-secret-token-999', $theirKey)->assertOk();
        $this->assertSame(0, CallRecord::count(), "this workspace sees nothing of the other one's call");
        $this->inWorkspace($other, fn () => $this->assertSame(1, CallRecord::count()));
    }

    public function test_after_disconnecting_the_address_stops_working(): void
    {
        ZoomConnection::disconnect();
        $this->deliver($this->event('phone.callee_missed', ['call_id' => 'x3']))->assertNotFound();
        $this->assertFalse(ZoomConnection::isConnected());
    }

    // ------------------------------------------------------------------ the calls

    public function test_an_answered_outbound_call_becomes_one_record_attached_to_the_lead_with_one_timeline_entry(): void
    {
        $this->answeredOutboundCall();

        $this->assertSame(1, CallRecord::count());
        $call = CallRecord::firstOrFail();
        $this->assertSame(['outbound', 'ended', 'matched', 190, true, 'rec-call-1'], [$call->direction, $call->status, $call->match_state, $call->talk_seconds, $call->has_recording, $call->recording_ref]);
        $this->assertSame($this->lead->id, $call->lead_id);
        $this->assertSame('2026-10-30 09:00:08', $call->answered_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-30 09:03:18', $call->ended_at->format('Y-m-d H:i:s'));

        $events = $this->lead->events()->where('type', 'like', 'call_%')->get();
        $this->assertCount(1, $events, 'one entry per call, not one per webhook');
        $this->assertStringContainsString('Outgoing call', $events->first()->message);
        $this->assertStringContainsString('3 min 10 s', $events->first()->message);
        $this->assertStringContainsString('Whether it was a real conversation is for a person to record', $events->first()->message);
    }

    public function test_an_answered_call_never_counts_as_first_contact_by_itself(): void
    {
        $this->answeredOutboundCall();
        $this->lead->refresh();

        $this->assertNull($this->lead->first_response_at, 'the phone system says answered, not that anything was discussed');
        $this->assertSame('pending', $this->lead->sla_status);
    }

    public function test_the_same_delivery_twice_changes_nothing(): void
    {
        $body = $this->event('phone.callee_missed', ['call_id' => 'dup-1', 'caller' => ['phone_number' => self::LEAD_PHONE], 'callee' => ['phone_number' => '+442071234567'], 'handup_result' => 'No Answer', 'ringing_start_time' => '2026-10-30T10:00:00Z', 'call_end_time' => '2026-10-30T10:00:30Z']);
        $this->deliver($body)->assertOk()->assertJsonPath('status', 'processed');
        $this->deliver($body)->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame(1, CallRecord::count());
        $this->assertSame(1, $this->lead->events()->where('type', 'like', 'call_%')->count());
        $this->assertSame(1, ProviderEvent::count());
    }

    public function test_missed_rejected_and_voicemail_calls_are_recorded_as_what_they_were(): void
    {
        $caller = ['phone_number' => self::LEAD_PHONE];
        $callee = ['phone_number' => '+442071234567'];
        $this->deliver($this->event('phone.callee_missed', ['call_id' => 'm1', 'caller' => $caller, 'callee' => $callee, 'handup_result' => 'No Answer']))->assertOk();
        $this->deliver($this->event('phone.callee_rejected', ['call_id' => 'r1', 'caller' => $caller, 'callee' => $callee]))->assertOk();
        $this->deliver($this->event('phone.voicemail_received', ['call_id' => 'v1', 'date_time' => '2026-10-30T11:00:00Z', 'caller_number' => self::LEAD_PHONE, 'callee_number' => '+442071234567', 'duration' => 20]))->assertOk();

        $this->assertSame(['missed', 'rejected', 'voicemail'], CallRecord::orderBy('id')->pluck('status')->all());
        $this->assertSame(['call_missed', 'call_rejected', 'call_voicemail'], $this->lead->events()->where('type', 'like', 'call_%')->pluck('type')->all());
        $this->assertNull($this->lead->refresh()->first_response_at);
        $this->assertStringContainsString('was not answered', $this->lead->events()->where('type', 'call_missed')->firstOrFail()->message);
    }

    public function test_a_call_that_was_answered_is_not_turned_into_missed_by_a_late_event(): void
    {
        $this->answeredOutboundCall('late-1');
        $this->deliver($this->event('phone.callee_missed', ['call_id' => 'late-1', 'handup_result' => 'Call Cancel']))->assertOk();
        $this->assertSame('ended', CallRecord::where('provider_call_id', 'late-1')->firstOrFail()->status);
    }

    public function test_the_events_of_one_call_arriving_in_the_wrong_order_end_in_the_same_record(): void
    {
        foreach (array_reverse($this->outboundCallEvents('rev-1', self::LEAD_PHONE)) as $event) {
            $this->deliver($event)->assertOk();
        }

        $call = CallRecord::where('provider_call_id', 'rev-1')->firstOrFail();
        $this->assertSame(1, CallRecord::count());
        $this->assertSame(['outbound', 'ended', 'matched', 190, true, 'rec-rev-1'], [$call->direction, $call->status, $call->match_state, $call->talk_seconds, $call->has_recording, $call->recording_ref]);
        $this->assertSame($this->lead->id, $call->lead_id);
        $this->assertCount(1, $this->lead->events()->where('type', 'like', 'call_%')->get(), 'still one entry per call');
    }

    // ------------------------------------------------------------------ matching

    public function test_a_call_is_attached_only_when_exactly_one_lead_has_the_number(): void
    {
        $twin = $this->lead('Pria', 'Twin', self::LEAD_PHONE);   // a second lead on the same number
        $this->answeredOutboundCall('amb-1');

        $call = CallRecord::firstOrFail();
        $this->assertSame(['ambiguous', null], [$call->match_state, $call->lead_id], 'two leads share the number, so the call waits for a person');
        $this->assertSame(0, $this->lead->events()->where('type', 'like', 'call_%')->count());
        $this->assertSame(0, $twin->events()->where('type', 'like', 'call_%')->count());
    }

    public function test_an_unknown_number_an_extension_and_a_duplicate_lead_do_not_match(): void
    {
        $this->answeredOutboundCall('none-1', '+4915112345678');
        $this->assertSame(['none', null], [CallRecord::where('provider_call_id', 'none-1')->value('match_state'), CallRecord::where('provider_call_id', 'none-1')->value('lead_id')]);

        $this->lead('Ext', 'Person', '1001');   // an extension is not a phone number
        $this->deliver($this->event('phone.callee_missed', ['call_id' => 'ext-1', 'caller' => ['phone_number' => '1001'], 'callee' => ['phone_number' => '+442071234567']]))->assertOk();
        $this->assertSame('none', CallRecord::where('provider_call_id', 'ext-1')->value('match_state'));

        $this->lead->update(['status' => 'duplicate']);
        $this->answeredOutboundCall('dup-2');
        $this->assertSame('none', CallRecord::where('provider_call_id', 'dup-2')->value('match_state'), 'a duplicate lead is not a place for a call');
    }

    // ------------------------------------------------------------------ review queue, contact and permissions

    public function test_a_manager_attaches_an_unmatched_call_and_it_reaches_the_timeline(): void
    {
        $this->answeredOutboundCall('unm-1', '+4915112345678');
        $call = CallRecord::firstOrFail();
        $manager = User::factory()->manager()->create(['name' => 'Mia Manager']);

        $this->actingAs($manager)->get('/calls?tab=unmatched')->assertOk()->assertSee('No lead has this number');
        $this->actingAs($manager)->post("/calls/{$call->uuid}/attach", ['lead' => 'no-such-lead'])->assertSessionHasErrors('lead_row_'.$call->id);
        $this->actingAs($manager)->post("/calls/{$call->uuid}/attach", ['lead' => 'https://app.example/leads/'.$this->lead->uuid])->assertRedirect();

        $call->refresh();
        $this->assertSame(['manual', $this->lead->id], [$call->match_state, $call->lead_id]);
        $this->assertSame(1, $this->lead->events()->where('type', 'call_attached')->count());
        $this->assertSame(1, AuditLog::where('action', 'call.attached')->count());
    }

    public function test_members_do_not_see_unmatched_calls_and_cannot_attach_or_review(): void
    {
        $this->answeredOutboundCall('unm-2', '+4915112345678');
        $call = CallRecord::firstOrFail();
        $member = User::factory()->agent()->create();

        $this->actingAs($member)->get('/calls')->assertOk()->assertDontSee('+4915112345678');
        $this->actingAs($member)->get('/calls?tab=unmatched')->assertOk()->assertDontSee('+4915112345678');
        $this->actingAs($member)->post("/calls/{$call->uuid}/attach", ['lead' => $this->lead->uuid])->assertNotFound();   // an unmatched call is not even visible to them
        $this->assertNull($call->refresh()->lead_id);

        $this->answeredOutboundCall('mine-1');
        $visible = CallRecord::where('provider_call_id', 'mine-1')->firstOrFail();
        $this->actingAs($member)->post("/calls/{$visible->uuid}/review", ['note' => 'x'])->assertForbidden();
        $this->actingAs($member)->post("/calls/{$visible->uuid}/attach", ['lead' => $this->lead->uuid])->assertForbidden();
        $this->assertNotSame('reviewed', $visible->refresh()->review_status);
    }

    public function test_a_manager_reviews_a_call_with_a_note_that_goes_on_the_lead(): void
    {
        $this->answeredOutboundCall();
        $call = CallRecord::firstOrFail();
        $manager = User::factory()->manager()->create(['name' => 'Mia Manager']);

        $this->actingAs($manager)->post("/calls/{$call->uuid}/review", ['note' => 'Good opening, ask about budget earlier'])->assertRedirect();
        $call->refresh();
        $this->assertSame(['reviewed', $manager->id], [$call->review_status, $call->reviewed_by]);
        $this->assertStringContainsString('Good opening', $this->lead->events()->where('type', 'call_reviewed')->firstOrFail()->message);
        $this->actingAs($manager)->get('/calls')->assertSee('Reviewed')->assertSee('Good opening');
        $this->actingAs($manager)->get('/calls?tab=unreviewed')->assertDontSee('Good opening');
    }

    public function test_a_person_can_confirm_that_an_answered_call_was_the_first_contact_but_not_an_unanswered_one(): void
    {
        $this->answeredOutboundCall();
        $answered = CallRecord::firstOrFail();
        $member = User::factory()->agent()->create(['name' => 'Mona Member']);

        $this->actingAs($member)->post("/calls/{$answered->uuid}/contact")->assertRedirect()->assertSessionHas('status');
        $this->lead->refresh();
        $this->assertSame('call', $this->lead->first_response_channel);
        $this->assertSame('Mona Member', $this->lead->first_response_by);
        $this->assertNotNull($this->lead->first_response_at);
        $this->actingAs($member)->post("/calls/{$answered->uuid}/contact")->assertSessionHas('error');

        $other = $this->lead('Tom', 'Becker', '+4915199988877');
        $this->deliver($this->event('phone.callee_missed', ['call_id' => 'nm-1', 'caller' => ['phone_number' => '+4915199988877'], 'callee' => ['phone_number' => '+442071234567']]))->assertOk();
        $missed = CallRecord::where('provider_call_id', 'nm-1')->firstOrFail();
        $this->actingAs($member)->post("/calls/{$missed->uuid}/contact")->assertSessionHas('error');
        $this->assertNull($other->refresh()->first_response_at);
    }

    public function test_a_limited_member_cannot_reach_the_calls_of_a_lead_they_may_not_read(): void
    {
        $this->answeredOutboundCall();
        $call = CallRecord::firstOrFail();
        $ana = User::factory()->agent()->create();
        $this->owner('Ana Agent')->update(['user_id' => $ana->id]);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();

        $this->actingAs($ana)->get('/calls')->assertOk()->assertDontSee('Emma');
        $this->actingAs($ana)->post("/calls/{$call->uuid}/contact")->assertNotFound();
        $this->actingAs($ana)->get("/leads/{$this->lead->uuid}")->assertNotFound();
        $this->assertNull($this->lead->refresh()->first_response_at);
    }

    public function test_the_lead_page_numbers_the_attempts_and_shows_the_gap_between_them(): void
    {
        $this->answeredOutboundCall('a-1');
        $this->deliver($this->event('phone.callee_missed', ['call_id' => 'a-2', 'ringing_start_time' => '2026-10-31T09:00:00Z', 'call_end_time' => '2026-10-31T09:00:30Z',
            'caller' => ['phone_number' => '+442071234567'], 'callee' => ['phone_number' => self::LEAD_PHONE], 'handup_result' => 'No Answer']))->assertOk();
        CallRecord::where('provider_call_id', 'a-2')->update(['direction' => 'outbound', 'to_number' => self::LEAD_PHONE, 'from_number' => '+442071234567']);

        $page = $this->actingAs(User::factory()->manager()->create())->get("/leads/{$this->lead->uuid}")->assertOk();
        $page->assertSee('Attempt 1')->assertSee('Attempt 2')->assertSee('after the previous call')->assertSee('A recording exists in Zoom')->assertSee('This was the first real contact');
        $this->assertStringContainsString('tel:+14155550142', $page->getContent());
    }

    // ------------------------------------------------------------------ connect screen

    public function test_connecting_zoom_stores_the_secret_encrypted_and_shows_the_address_only_to_admins(): void
    {
        ZoomConnection::disconnect();
        $admin = User::factory()->admin()->create();
        $member = User::factory()->agent()->create();
        $secret = 'my-zoom-secret-token-0987654321';

        $this->actingAs($member)->post('/settings/integrations/zoom', ['secret_token' => $secret])->assertForbidden();
        $this->actingAs($admin)->post('/settings/integrations/zoom', ['secret_token' => 'short'])->assertSessionHasErrors('secret_token');
        $this->actingAs($admin)->post('/settings/integrations/zoom', ['secret_token' => $secret, 'webhook_account_id' => 'bad id!'])->assertSessionHasErrors('webhook_account_id');
        $this->actingAs($admin)->post('/settings/integrations/zoom', ['secret_token' => $secret, 'webhook_account_id' => 'ACC_9'])->assertRedirect();

        $this->assertTrue(ZoomConnection::isConnected());
        $this->assertSame($secret, ZoomConnection::secret());
        $this->assertNotSame($secret, Setting::get('zoom.secret_token'));
        $page = $this->actingAs($admin)->get('/settings/integrations')->assertOk();
        $this->assertStringContainsString('/api/v1/zoom/webhook/'.ZoomConnection::key(), $page->getContent());
        $this->assertStringNotContainsString($secret, $page->getContent());
        $page->assertSee('Proven against Zoom')->assertSee('no live Zoom account has delivered one');
        $this->assertStringNotContainsString(ZoomConnection::key(), $this->actingAs($member)->get('/settings/integrations')->getContent(), 'the address is for admins');
        $this->assertStringNotContainsString($secret, json_encode(AuditLog::where('action', 'integration.zoom_connected')->first()->meta));

        $this->actingAs($admin)->delete('/settings/integrations/zoom')->assertRedirect();
        $this->assertFalse(ZoomConnection::isConnected());
        $this->assertSame(1, AuditLog::where('action', 'integration.zoom_disconnected')->count());
    }

    public function test_the_calls_page_says_when_nothing_is_connected(): void
    {
        ZoomConnection::disconnect();
        $this->actingAs(User::factory()->agent()->create())->get('/calls')->assertOk()->assertSee('No phone system is connected');
    }
}
