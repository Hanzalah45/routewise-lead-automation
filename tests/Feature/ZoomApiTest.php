<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CallRecord;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Services\Calls\ZoomApi;
use App\Services\Calls\ZoomConnection;
use App\Services\Calls\ZoomHistorySync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Zoom Server-to-Server OAuth, call history and recordings, all against faked Zoom responses. Never run against a live Zoom account. */
class ZoomApiTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private const PHONE = '+14155550142';
    private const CLIENT_SECRET = 'client-secret-value-ZZZ-9876543210';

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace->forceFill(['timezone' => 'UTC'])->save();
        ZoomConnection::save('webhook-secret-token-123', 'ACC12345');
        ZoomConnection::saveApi('ACC12345', 'CLIENTID123', self::CLIENT_SECRET);
        Cache::flush();
    }

    private function lead(): Lead
    {
        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Priya', 'last_name' => 'Nair', 'phone' => self::PHONE, 'phone_e164' => self::PHONE,
            'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function fakeZoom(array $history = [], array $extra = []): void
    {
        Http::fake($extra + [
            'zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-abc', 'expires_in' => 3600]),
            'api.zoom.us/v2/phone/call_history*' => Http::response(['call_logs' => $history, 'next_page_token' => '']),
        ]);
    }

    private function row(string $id, array $over = []): array
    {
        return $over + ['call_id' => $id, 'direction' => 'outbound', 'caller_number' => '+442071234567', 'callee_number' => self::PHONE, 'date_time' => '2026-10-30T09:00:00Z',
            'answer_start_time' => '2026-10-30T09:00:08Z', 'end_time' => '2026-10-30T09:03:18Z', 'duration' => 190, 'call_result' => 'Call connected', 'has_recording' => true, 'recording_id' => 'rec-'.$id];
    }

    public function test_the_token_request_uses_basic_auth_the_account_and_is_cached(): void
    {
        $this->fakeZoom();
        $api = app(ZoomApi::class);
        $this->assertSame('tok-abc', $api->token());
        $this->assertSame('tok-abc', $api->token());

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'grant_type=account_credentials') && str_contains($r->url(), 'account_id=ACC12345')
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('CLIENTID123:'.self::CLIENT_SECRET)));
    }

    public function test_a_refused_token_gives_a_plain_reason_without_the_secret(): void
    {
        Http::fake(['zoom.us/oauth/token*' => Http::response(['reason' => 'Invalid client_id or client_secret', 'error' => 'invalid_client'], 400)]);
        $error = app(ZoomApi::class)->check();

        $this->assertStringContainsString('Invalid client_id or client_secret', $error);
        $this->assertStringNotContainsString(self::CLIENT_SECRET, $error);
    }

    public function test_history_rows_become_records_on_the_lead_and_running_it_twice_changes_nothing(): void
    {
        $lead = $this->lead();
        $this->fakeZoom([$this->row('h-1'), $this->row('h-2', ['direction' => 'inbound', 'caller_number' => self::PHONE, 'callee_number' => '+442071234567', 'call_result' => 'No Answer', 'answer_start_time' => null, 'duration' => 0, 'has_recording' => false])]);

        $first = app(ZoomHistorySync::class)->run(7);
        $second = app(ZoomHistorySync::class)->run(7);

        $this->assertSame(2, $first['read']);
        $this->assertSame(2, CallRecord::count());
        $answered = CallRecord::where('provider_call_id', 'h-1')->firstOrFail();
        $this->assertSame(['ended', 190, true, 'rec-h-1', $lead->id], [$answered->status, $answered->talk_seconds, $answered->has_recording, $answered->recording_ref, $answered->lead_id]);
        $this->assertSame('missed', CallRecord::where('provider_call_id', 'h-2')->value('status'));
        $this->assertSame(2, $lead->events()->where('type', 'like', 'call_%')->count(), 'one entry per call, even after two runs');
        $this->assertNull($lead->refresh()->first_response_at, 'history never counts as first contact');
        $this->assertNotNull(Setting::get('zoom.last_sync_at'));
    }

    public function test_a_new_unanswered_call_whose_result_is_worded_unexpectedly_still_syncs(): void
    {
        // Seen live (3 Nov 2026): a new row with a result Routewise does not know gave a null status and failed the whole sync.
        $this->lead();
        $this->fakeZoom([$this->row('odd-1', ['call_result' => 'Hang Up', 'answer_start_time' => null, 'duration' => 0, 'has_recording' => false])]);

        $run = app(ZoomHistorySync::class)->run(7);

        $this->assertSame(1, $run['read']);
        $this->assertSame('ended', CallRecord::where('provider_call_id', 'odd-1')->value('status'));
        $this->assertNull(Setting::get('zoom.last_sync_error'));
    }

    public function test_history_fills_a_call_the_webhook_already_started_without_duplicating_it(): void
    {
        $this->lead();
        CallRecord::create(['uuid' => (string) Str::uuid(), 'provider' => 'zoom', 'provider_call_id' => 'h-3', 'direction' => 'unknown', 'status' => 'connected', 'from_number' => '+442071234567', 'to_number' => self::PHONE, 'match_state' => 'none']);
        $this->fakeZoom([$this->row('h-3')]);
        app(ZoomHistorySync::class)->run(7);

        $this->assertSame(1, CallRecord::count());
        $this->assertSame(['outbound', 'ended', 190], [CallRecord::first()->direction, CallRecord::first()->status, CallRecord::first()->talk_seconds]);
    }

    public function test_history_follows_paging_and_stops_on_an_error_without_losing_what_was_read(): void
    {
        $this->lead();
        Http::fake([
            'zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-abc']),
            'api.zoom.us/v2/phone/call_history*' => Http::sequence()->push(['call_logs' => [$this->row('p-1')], 'next_page_token' => 'NEXT'])->push(['call_logs' => [$this->row('p-2')], 'next_page_token' => ''])->push('x', 500),
        ]);
        $this->assertSame(2, app(ZoomHistorySync::class)->run(7)['read']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'next_page_token=NEXT'));

        $this->expectException(\RuntimeException::class);
        app(ZoomHistorySync::class)->run(7);
    }

    public function test_the_command_syncs_connected_workspaces_and_records_a_failure_instead_of_crashing(): void
    {
        $this->lead();
        $this->fakeZoom([$this->row('c-1')]);
        $this->artisan('zoom:sync')->assertSuccessful();
        $this->assertSame(1, CallRecord::count());

        Http::swap(new \Illuminate\Http\Client\Factory());   // earlier fakes would otherwise still answer first
        Http::fake(['zoom.us/oauth/token*' => Http::response(['reason' => 'bad'], 401)]);
        Cache::flush();
        $this->artisan('zoom:sync')->assertSuccessful();
        Setting::flush();
        $this->assertStringContainsString('did not accept', (string) Setting::get('zoom.last_sync_error'));
    }

    public function test_the_api_form_is_for_admins_and_the_secret_is_never_shown_or_audited(): void
    {
        ZoomConnection::disconnectApi();
        $admin = User::factory()->admin()->create();
        $member = User::factory()->agent()->create();
        $payload = ['account_id' => 'ACC12345', 'client_id' => 'CLIENTID123', 'client_secret' => self::CLIENT_SECRET];

        $this->actingAs($member)->post('/settings/integrations/zoom/api', $payload)->assertForbidden();
        $this->actingAs($admin)->post('/settings/integrations/zoom/api', ['client_secret' => 'short'] + $payload)->assertSessionHasErrors('client_secret');
        $this->actingAs($admin)->post('/settings/integrations/zoom/api', $payload)->assertRedirect();

        $this->assertTrue(ZoomConnection::hasApi());
        $this->assertNotSame(self::CLIENT_SECRET, Setting::get('zoom.client_secret'));
        $page = $this->actingAs($admin)->get('/settings/integrations')->assertOk()->assertSee('Saved, not checked with Zoom yet');
        $this->assertStringNotContainsString(self::CLIENT_SECRET, $page->getContent());
        $this->assertStringNotContainsString(self::CLIENT_SECRET, json_encode(AuditLog::all()->pluck('meta')));

        $this->fakeZoom();
        $this->actingAs($admin)->post('/settings/integrations/zoom/check')->assertSessionHas('status');
        $this->actingAs($admin)->get('/settings/integrations')->assertSee('Zoom issued a token');
        $this->actingAs($admin)->delete('/settings/integrations/zoom/api')->assertRedirect();
        $this->assertFalse(ZoomConnection::hasApi());
        $this->assertTrue(ZoomConnection::isConnected(), 'the webhook connection is untouched');
    }

    public function test_a_failed_check_is_shown_as_an_error_not_as_connected(): void
    {
        Http::fake(['zoom.us/oauth/token*' => Http::response(['reason' => 'Invalid client_id or client_secret'], 400)]);
        $this->actingAs(User::factory()->admin()->create())->post('/settings/integrations/zoom/check')->assertSessionHas('error');
        $this->assertNull(Setting::get('zoom.api_checked_at'));
    }

    public function test_managers_play_a_recording_through_routewise_and_it_is_audited(): void
    {
        $lead = $this->lead();
        $this->fakeZoom([$this->row('r-1')], [
            'api.zoom.us/v2/phone/recordings*' => Http::response(['recordings' => [['id' => 'rec-other', 'call_id' => 'x', 'download_url' => 'https://zoom.us/v2/phone/recording/download/nope'], ['id' => 'rec-r-1', 'call_id' => 'r-1', 'download_url' => 'https://file.zoom.us/rec/download/abc', 'duration' => 190]], 'next_page_token' => '']),
            'file.zoom.us/*' => Http::response('FAKE-AUDIO-BYTES', 200, ['Content-Type' => 'audio/mpeg']),
        ]);
        app(ZoomHistorySync::class)->run(7);
        $call = CallRecord::firstOrFail();

        $manager = User::factory()->manager()->create();
        $response = $this->actingAs($manager)->get("/calls/{$call->uuid}/recording")->assertOk();
        $this->assertSame('FAKE-AUDIO-BYTES', $response->getContent());
        $this->assertSame('16', $response->headers->get('Content-Length'));
        $this->assertSame('bytes', $response->headers->get('Accept-Ranges'));
        $this->assertStringContainsString('audio/mpeg', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(1, AuditLog::where('action', 'call.recording_played')->count());
        $this->actingAs($manager)->get("/leads/{$lead->uuid}")->assertSee('<audio', false);

        $this->actingAs(User::factory()->agent()->create())->get("/calls/{$call->uuid}/recording")->assertForbidden();
    }

    public function test_a_player_can_seek_and_only_the_start_of_a_recording_counts_as_a_play(): void
    {
        $this->lead();
        $this->fakeZoom([$this->row('r-6')], [
            'api.zoom.us/v2/phone/recordings*' => Http::response(['recordings' => [['id' => 'rec-r-6', 'call_id' => 'r-6', 'download_url' => 'https://file.zoom.us/rec/download/abc']]]),
            'file.zoom.us/*' => fn () => Http::response('0123456789', 200, ['Content-Type' => 'audio/mpeg']),   // a new body per request, as Zoom sends
        ]);
        app(ZoomHistorySync::class)->run(7);
        $call = CallRecord::firstOrFail();
        $manager = User::factory()->manager()->create();

        $start = $this->actingAs($manager)->get("/calls/{$call->uuid}/recording", ['Range' => 'bytes=0-3'])->assertStatus(206);
        $this->assertSame(['0123', 'bytes 0-3/10', '4'], [$start->getContent(), $start->headers->get('Content-Range'), $start->headers->get('Content-Length')]);
        $tail = $this->actingAs($manager)->get("/calls/{$call->uuid}/recording", ['Range' => 'bytes=7-'])->assertStatus(206);
        $this->assertSame('789', $tail->getContent());
        $this->actingAs($manager)->get("/calls/{$call->uuid}/recording", ['Range' => 'bytes=50-60'])->assertStatus(416);

        $this->assertSame(1, AuditLog::where('action', 'call.recording_played')->count(), 'a seek is not a second play');
    }
    public function test_a_recording_address_that_is_not_zoom_is_never_fetched_with_the_token(): void
    {
        $this->lead();
        $this->fakeZoom([$this->row('r-2')], ['api.zoom.us/v2/phone/recordings*' => Http::response(['recordings' => [['id' => 'rec-r-2', 'call_id' => 'r-2', 'download_url' => 'https://evil.example/steal']]])]);
        app(ZoomHistorySync::class)->run(7);
        $call = CallRecord::firstOrFail();

        $this->actingAs(User::factory()->manager()->create())->get("/calls/{$call->uuid}/recording")->assertRedirect()->assertSessionHas('error');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'evil.example'));
    }

    public function test_a_real_history_row_that_says_recorded_marks_the_call_recorded_and_is_found_by_its_call_id(): void
    {
        $this->lead();
        $row = $this->row('r-4');
        unset($row['has_recording'], $row['recording_id']);
        $row['recording_status'] = 'recorded';
        $this->fakeZoom([$row], [
            'api.zoom.us/v2/phone/recordings*' => Http::response(['recordings' => [['id' => 'other-id', 'call_id' => 'r-4', 'download_url' => 'https://zoom.us/v2/phone/recording/download/file-1']]]),
            'zoom.us/v2/phone/recording/download/file-1' => Http::response('AUDIO', 200, ['Content-Type' => 'audio/mpeg']),
        ]);
        app(ZoomHistorySync::class)->run(7);
        $call = CallRecord::firstOrFail();
        $this->assertTrue($call->has_recording);

        $this->actingAs(User::factory()->manager()->create())->get("/calls/{$call->uuid}/recording")->assertOk();
        Http::assertSent(fn ($r) => str_contains($r->url(), '/phone/recordings') && str_contains($r->url(), 'from=2026-10-29') && str_contains($r->url(), 'to=2026-10-31'));
    }

    public function test_a_recording_zoom_does_not_list_gives_not_found(): void
    {
        $this->lead();
        $this->fakeZoom([$this->row('r-5')], ['api.zoom.us/v2/phone/recordings*' => Http::response(['recordings' => []])]);
        app(ZoomHistorySync::class)->run(7);
        $call = CallRecord::firstOrFail();

        $this->actingAs(User::factory()->manager()->create())->get("/calls/{$call->uuid}/recording")->assertNotFound();
    }
    public function test_without_api_credentials_there_is_no_player_and_the_route_says_not_found(): void
    {
        $this->lead();
        $this->fakeZoom([$this->row('r-3')]);
        app(ZoomHistorySync::class)->run(7);
        ZoomConnection::disconnectApi();
        $call = CallRecord::firstOrFail();
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->get("/calls/{$call->uuid}/recording")->assertNotFound();
        $this->actingAs($manager)->get('/calls')->assertDontSee('<audio', false)->assertSee('Recording exists in Zoom');
    }

    public function test_the_lead_page_offers_the_zoom_call_link_only_when_zoom_is_connected_and_says_it_is_unconfirmed(): void
    {
        $lead = $this->lead();
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->get("/leads/{$lead->uuid}")->assertSee('zoomphonecall://+14155550142', false)->assertSee('Not confirmed against a live Zoom install');

        ZoomConnection::disconnect();
        $this->actingAs($manager)->get("/leads/{$lead->uuid}")->assertDontSee('zoomphonecall', false);
    }
}
