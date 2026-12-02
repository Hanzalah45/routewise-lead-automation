<?php

namespace Tests\Feature;

use App\Models\Connector;
use App\Models\ConnectorDelivery;
use App\Models\Lead;
use App\Models\User;
use App\Services\Connectors\ConnectorPush;
use App\Services\Connectors\SafeUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Layer mode: a copy of every saved lead goes to the client's own HubSpot, Pipedrive or web address, safely, once, with a log. No real vendor is called in these tests. */
class ConnectorsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $member;
    private const TOKEN = 'pat-na1-AAAA-1111-2222-3333';

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        SafeUrl::$resolver = fn (string $host) => ['93.184.216.34'];
        config(['routewise.crm.backoff_seconds' => [30, 120, 600, 1800]]);
    }

    protected function tearDown(): void
    {
        SafeUrl::$resolver = null;
        parent::tearDown();
    }

    private function lead(string $first = 'Emma', array $o = []): Lead
    {
        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Anderson', 'email' => Str::lower($first).Str::random(4).'@bright.example',
            'email_normalized' => Str::lower($first).Str::random(4).'@bright.example', 'phone' => '+14155550123', 'phone_e164' => '+14155550123', 'company' => 'Bright Dental', 'job_title' => 'Owner', 'country' => 'US',
            'message' => 'I need a quote for two rooms.', 'consent' => true, 'score' => 72, 'tier' => 'hot', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
    }

    private function connector(string $kind = 'hubspot', array $secrets = [], array $o = []): Connector
    {
        $c = new Connector($o + ['kind' => $kind, 'name' => ucfirst($kind).' main', 'active' => true]);
        $c->setSecrets($secrets ?: match ($kind) { 'webhook' => ['url' => 'https://hooks.example.com/catch/abc', 'secret' => 'rws_test_secret'], default => ['token' => self::TOKEN] });
        $c->save();

        return $c;
    }

    /** Replaces earlier fakes: Laravel keeps the first matching stub, so a second Http::fake would never be reached. */
    private function fake(array $stubs): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake($stubs);
    }

    private function push(): int
    {
        return app(ConnectorPush::class)->runDue();
    }

    private function create(array $d, ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->post('/settings/connectors', $d);
    }

    // ---- setting up

    public function test_an_admin_connects_hubspot_and_the_token_is_stored_encrypted_and_never_shown_again(): void
    {
        $r = $this->create(['kind' => 'hubspot', 'name' => 'Our HubSpot', 'token' => self::TOKEN])->assertSessionHasNoErrors();
        $c = Connector::sole();
        $r->assertRedirect('/settings/connectors/'.$c->uuid);
        $this->assertSame(['token' => self::TOKEN], $c->secrets());
        $this->assertStringNotContainsString(self::TOKEN, (string) DB::table('connectors')->value('credentials'), 'only the encrypted form is stored');
        $this->assertStringNotContainsString(self::TOKEN, json_encode($c->toArray()));

        $page = $this->actingAs($this->admin)->get('/settings/connectors/'.$c->uuid)->assertOk()->assertSee('Our HubSpot');
        $this->assertStringNotContainsString(self::TOKEN, $page->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'connector.created']);
    }

    public function test_a_web_address_connector_shows_its_signing_key_once(): void
    {
        $r = $this->create(['kind' => 'webhook', 'name' => 'Sheet', 'url' => 'https://hooks.example.com/catch/abc'])->assertSessionHasNoErrors();
        $key = $r->getSession()->get('signing_secret');
        $this->assertStringStartsWith('rws_', $key);
        $c = Connector::sole();
        $this->assertSame($key, $c->secrets()['secret']);
        $this->actingAs($this->admin)->withSession(['signing_secret' => $key])->get('/settings/connectors/'.$c->uuid)->assertSee($key);
        $again = $this->actingAs($this->admin)->get('/settings/connectors/'.$c->uuid)->assertOk();
        $this->assertStringNotContainsString($key, $again->getContent());
        $this->assertStringNotContainsString('hooks.example.com/catch/abc', $again->getContent(), 'the secret path of the address is not shown, only its host');
        $again->assertSee('hooks.example.com');
    }

    public function test_only_admins_and_owners_can_see_or_change_connectors(): void
    {
        $c = $this->connector();
        foreach ([$this->member, User::factory()->viewer()->create()] as $u) {
            $this->actingAs($u)->get('/settings/connectors')->assertForbidden();
            $this->actingAs($u)->get('/settings/connectors/'.$c->uuid)->assertForbidden();
            $this->create(['kind' => 'hubspot', 'name' => 'X', 'token' => self::TOKEN], $u)->assertForbidden();
            $this->actingAs($u)->put('/settings/connectors/'.$c->uuid, ['name' => 'Hacked'])->assertForbidden();
            $this->actingAs($u)->delete('/settings/connectors/'.$c->uuid)->assertForbidden();
            $this->actingAs($u)->post('/settings/connectors/'.$c->uuid.'/test')->assertForbidden();
            $this->actingAs($u)->get('/settings/connectors/'.$c->uuid.'/deliveries')->assertForbidden();
        }
        $this->assertSame('Hubspot main', $c->fresh()->name);
    }

    public function test_bad_tokens_and_names_are_refused(): void
    {
        foreach (['', 'short', 'has space in it 12345', "line\nbreak12345", '<script>alert(1)</script>', str_repeat('a', 301)] as $token) {
            $this->create(['kind' => 'hubspot', 'name' => 'X1', 'token' => $token])->assertSessionHasErrors('token');
        }
        $this->create(['kind' => 'hubspot', 'name' => '', 'token' => self::TOKEN])->assertSessionHasErrors('name');
        $this->create(['kind' => 'hubspot', 'name' => str_repeat('n', 81), 'token' => self::TOKEN])->assertSessionHasErrors('name');
        $this->create(['kind' => 'hubspot', 'name' => ['x'], 'token' => self::TOKEN])->assertSessionHasErrors('name');
        $this->create(['kind' => 'hubspot', 'name' => 'Ok', 'token' => [self::TOKEN]])->assertSessionHasErrors('token');
        $this->create(['kind' => 'salesforce', 'name' => 'Ok', 'token' => self::TOKEN])->assertSessionHasErrors('kind');
        $this->create(['name' => 'Ok', 'token' => self::TOKEN])->assertSessionHasErrors('kind');
        $this->assertSame(0, Connector::count());
    }

    #[DataProvider('unsafeAddresses')]
    public function test_a_web_address_that_could_reach_a_private_network_is_refused(string $url): void
    {
        $this->create(['kind' => 'webhook', 'name' => 'Bad', 'url' => $url])->assertSessionHasErrors('url');
        $this->assertSame(0, Connector::count());
    }

    public static function unsafeAddresses(): array
    {
        return [['http://hooks.example.com/x'], ['https://127.0.0.1/x'], ['https://10.0.0.5/x'], ['https://192.168.1.10/x'], ['https://172.16.0.1/x'], ['https://169.254.169.254/latest/meta-data'],
            ['https://[::1]/x'], ['https://[::ffff:127.0.0.1]/x'], ['https://0.0.0.0/x'], ['https://localhost/x'], ['https://intranet/x'], ['https://user:pw@hooks.example.com/x'],
            ['https://hooks.example.com:22/x'], ['https://hooks.example.com:6379/x'], ["https://hooks.example.com/a b"], ['ftp://hooks.example.com/x'], ['javascript:alert(1)'], ['hooks.example.com/x'], [''],
            ['https://hooks.example.com/'.str_repeat('a', 500)], ['https://[fd00::1]/x'], ['https://100.64.0.1/x']];
    }

    public function test_a_name_that_resolves_to_a_private_address_or_nowhere_is_refused(): void
    {
        SafeUrl::$resolver = fn () => ['10.1.2.3'];
        $this->create(['kind' => 'webhook', 'name' => 'Sneaky', 'url' => 'https://rebind.example.com/x'])->assertSessionHasErrors('url');
        SafeUrl::$resolver = fn () => ['93.184.216.34', '127.0.0.1'];
        $this->create(['kind' => 'webhook', 'name' => 'Mixed', 'url' => 'https://mixed.example.com/x'])->assertSessionHasErrors('url');
        SafeUrl::$resolver = fn () => [];
        $this->create(['kind' => 'webhook', 'name' => 'Nowhere', 'url' => 'https://nothing.example.com/x'])->assertSessionHasErrors('url');
        $this->assertSame(0, Connector::count());
    }

    public function test_the_address_is_checked_again_at_send_time_and_nothing_is_sent_if_it_now_points_inside(): void
    {
        Http::fake();
        $c = $this->connector('webhook');
        $this->lead();
        app(ConnectorPush::class)->enqueue(Lead::first());
        SafeUrl::$resolver = fn () => ['169.254.169.254'];
        $this->push();
        Http::assertNothingSent();
        $d = ConnectorDelivery::sole();
        $this->assertSame('dead', $d->status);
        $this->assertStringContainsString('private network', $d->error);
    }

    public function test_the_limit_is_five_tools(): void
    {
        foreach (range(1, 5) as $i) {
            $this->connector('hubspot', ['token' => self::TOKEN.$i], ['name' => 'T'.$i]);
        }
        $this->create(['kind' => 'hubspot', 'name' => 'Sixth', 'token' => self::TOKEN])->assertRedirect('/settings/connectors')->assertSessionHas('error');
        $this->assertSame(5, Connector::count());
    }

    public function test_editing_keeps_the_saved_secret_unless_a_new_one_is_typed_and_can_pause(): void
    {
        $c = $this->connector();
        $this->actingAs($this->admin)->put('/settings/connectors/'.$c->uuid, ['name' => 'Renamed', 'token' => '', 'active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(self::TOKEN, $c->fresh()->secrets()['token']);
        $this->assertSame('Renamed', $c->fresh()->name);

        $this->actingAs($this->admin)->put('/settings/connectors/'.$c->uuid, ['name' => 'Renamed', 'token' => 'pat-new-token-9999'])->assertSessionHasNoErrors();
        $this->assertSame('pat-new-token-9999', $c->fresh()->secrets()['token']);
        $this->assertFalse($c->fresh()->active, 'an unticked box means paused');
    }

    public function test_connectors_of_one_workspace_are_invisible_and_untouchable_from_another(): void
    {
        $c = $this->connector();
        $other = $this->makeWorkspace('Other Co');
        $outsider = $this->inWorkspace($other, fn () => User::factory()->admin()->create());
        $this->actingAs($outsider)->get('/settings/connectors/'.$c->uuid)->assertNotFound();
        $this->actingAs($outsider)->delete('/settings/connectors/'.$c->uuid)->assertNotFound();
        $this->actingAs($outsider)->post('/settings/connectors/'.$c->uuid.'/test')->assertNotFound();
        $this->actingAs($outsider)->get('/settings/connectors')->assertOk()->assertDontSee('Hubspot main');
        $this->assertSame(1, Connector::count());
    }

    public function test_html_in_names_and_lead_data_is_shown_as_text(): void
    {
        $c = $this->connector('hubspot', [], ['name' => '<img src=x onerror=alert(1)>']);
        $lead = $this->lead('<b>Bold</b>');
        ConnectorDelivery::create(['connector_id' => $c->id, 'lead_id' => $lead->id, 'status' => 'dead', 'error' => '<script>alert(2)</script>', 'attempts' => 5]);
        foreach (['/settings/connectors', '/settings/connectors/'.$c->uuid, '/settings/connectors/'.$c->uuid.'/deliveries'] as $path) {
            $html = $this->actingAs($this->admin)->get($path)->assertOk()->getContent();
            $this->assertStringNotContainsString('<img src=x', $html);
            $this->assertStringNotContainsString('<script>alert(2)', $html);
        }
    }

    // ---- HubSpot

    public function test_a_new_person_is_created_in_hubspot_with_standard_fields_only_and_a_note(): void
    {
        Http::fake([
            'api.hubapi.com/crm/v3/objects/contacts/search' => Http::response(['results' => []]),
            'api.hubapi.com/crm/v3/objects/contacts' => Http::response(['id' => '501'], 201),
            'api.hubapi.com/crm/v3/objects/notes' => Http::response(['id' => '9'], 201),
        ]);
        $this->connector();
        $lead = $this->lead('Emma', ['message' => '<b>Hi</b> & thanks']);
        $this->assertSame(1, app(ConnectorPush::class)->enqueue($lead));
        $this->assertSame(1, $this->push());

        $d = ConnectorDelivery::sole();
        $this->assertSame(['sent', '501', 1], [$d->status, $d->external_id, $d->attempts]);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.hubapi.com/crm/v3/objects/contacts' && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN)
            && array_keys($r['properties']) === ['email', 'firstname', 'lastname', 'phone', 'company', 'jobtitle'] && $r['properties']['firstname'] === 'Emma');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/notes') && $r['associations'][0]['to']['id'] === '501' && $r['associations'][0]['types'][0]['associationTypeId'] === 202
            && str_contains($r['properties']['hs_note_body'], '&lt;b&gt;Hi&lt;/b&gt; &amp; thanks') && ! str_contains($r['properties']['hs_note_body'], '<b>'));
        $this->assertTrue($lead->fresh()->events->contains('type', 'connector_sent'));
        $this->assertNotNull(Connector::sole()->last_ok_at);
    }

    public function test_a_person_already_in_hubspot_is_not_changed_only_a_note_is_added(): void
    {
        Http::fake([
            'api.hubapi.com/crm/v3/objects/contacts/search' => Http::response(['results' => [['id' => '77']]]),
            'api.hubapi.com/crm/v3/objects/notes' => Http::response(['id' => '9'], 201),
        ]);
        $this->connector();
        app(ConnectorPush::class)->enqueue($this->lead());
        $this->push();
        $this->assertSame('77', ConnectorDelivery::sole()->external_id);
        Http::assertNotSent(fn (HttpRequest $r) => $r->url() === 'https://api.hubapi.com/crm/v3/objects/contacts');
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'PATCH');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/notes') && $r['associations'][0]['to']['id'] === '77');
    }

    public function test_hubspot_refusing_the_token_stops_at_once_with_a_clear_reason(): void
    {
        Http::fake(['api.hubapi.com/*' => Http::response(['message' => 'Invalid token'], 401)]);
        $this->connector();
        $lead = $this->lead();
        app(ConnectorPush::class)->enqueue($lead);
        $this->push();
        $d = ConnectorDelivery::sole();
        $this->assertSame(['dead', 1, 401], [$d->status, $d->attempts, $d->http_status]);
        $this->assertStringContainsString('rejected the credentials', $d->error);
        $this->assertTrue($lead->fresh()->events->contains('type', 'connector_failed'));
        $this->assertNotNull(Connector::sole()->last_error);
        $this->actingAs($this->admin)->get('/settings/connectors')->assertSee('Needs attention');
    }

    public function test_a_busy_or_failing_vendor_is_retried_with_growing_waits_then_stops_after_five(): void
    {
        Http::fake(['api.hubapi.com/*' => Http::response('', 503)]);
        $this->connector();
        app(ConnectorPush::class)->enqueue($this->lead());
        $expected = [60, 300, 1800, 7200];
        foreach ($expected as $i => $seconds) {
            $this->push();
            $d = ConnectorDelivery::sole();
            $this->assertSame(['pending', $i + 1], [$d->status, $d->attempts]);
            $this->assertEqualsWithDelta($seconds, now()->diffInSeconds($d->next_attempt_at, false), 3);
            $this->travel($seconds + 5)->seconds();
        }
        $this->push();
        $d = ConnectorDelivery::sole();
        $this->assertSame(['dead', 5], [$d->status, $d->attempts]);
        $this->assertNull($d->next_attempt_at);
        $this->assertSame(0, $this->push(), 'a stopped copy is not tried again by itself');
    }

    public function test_a_rate_limit_answer_is_waited_out_and_a_person_can_send_a_stopped_copy_again(): void
    {
        Http::fake(['api.hubapi.com/*' => Http::response('', 429, ['Retry-After' => '900'])]);
        $c = $this->connector();
        app(ConnectorPush::class)->enqueue($this->lead());
        $this->push();
        $this->assertEqualsWithDelta(900, now()->diffInSeconds(ConnectorDelivery::sole()->next_attempt_at, false), 3);

        ConnectorDelivery::query()->update(['status' => 'dead', 'attempts' => 5]);
        $this->fake([
            'api.hubapi.com/crm/v3/objects/contacts/search' => Http::response(['results' => [['id' => '5']]]),
            'api.hubapi.com/crm/v3/objects/notes' => Http::response(['id' => '9'], 201),
        ]);
        $d = ConnectorDelivery::sole();
        $this->actingAs($this->admin)->post("/settings/connectors/{$c->uuid}/deliveries/{$d->id}/retry")->assertRedirect()->assertSessionHas('status');
        $this->assertSame(['sent', 1], [$d->fresh()->status, $d->fresh()->attempts]);
    }

    // ---- Pipedrive

    public function test_pipedrive_gets_a_person_a_lead_and_a_note_and_an_existing_person_is_reused(): void
    {
        Http::fake([
            'api.pipedrive.com/v1/persons/search*' => Http::sequence()->push(['data' => ['items' => []]])->push(['data' => ['items' => [['item' => ['id' => 42]]]]]),
            'api.pipedrive.com/v1/persons' => Http::response(['data' => ['id' => 41]], 201),
            'api.pipedrive.com/v1/leads*' => Http::response(['data' => ['id' => 'abc-123']], 201),
            'api.pipedrive.com/v1/notes' => Http::response(['data' => ['id' => 1]], 201),
        ]);
        $this->connector('pipedrive');
        app(ConnectorPush::class)->enqueue($this->lead('Emma'));
        app(ConnectorPush::class)->enqueue($this->lead('Sam'));
        $this->assertSame(2, $this->push());

        $this->assertSame(['abc-123', 'abc-123'], ConnectorDelivery::orderBy('id')->pluck('external_id')->all());
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.pipedrive.com/v1/persons' && $r->hasHeader('x-api-token', self::TOKEN) && $r['email'][0]['value'] !== null && str_starts_with($r['name'], 'Emma'));
        Http::assertSentCount(9);   // Emma: search, person, existing-lead check, lead, note. Sam: search (found), existing-lead check, lead, note
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/leads') && $r['person_id'] === 41 && str_contains($r['title'], 'Bright Dental'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/leads') && $r['person_id'] === 42);
    }

    public function test_pipedrive_errors_are_sorted_into_retry_or_stop(): void
    {
        Http::fake(['api.pipedrive.com/*' => Http::response(['error' => 'Unauthorized'], 401)]);
        $this->connector('pipedrive');
        app(ConnectorPush::class)->enqueue($this->lead());
        $this->push();
        $this->assertSame('dead', ConnectorDelivery::sole()->status);

        ConnectorDelivery::query()->delete();
        $this->fake(['api.pipedrive.com/*' => Http::response(['error' => 'boom'], 500)]);
        app(ConnectorPush::class)->enqueue($this->lead('Sam'));
        $this->push();
        $this->assertSame('pending', ConnectorDelivery::sole()->status);
    }

    // ---- web address

    public function test_a_web_address_gets_one_signed_json_message_with_the_enquiry_and_nothing_internal(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
        $this->connector('webhook');
        $lead = $this->lead('Emma');
        $lead->tags()->attach(\App\Models\Tag::create(['name' => 'VIP', 'slug' => 'vip'])->id);
        $field = \App\Models\CustomField::create(['name' => 'Postcode', 'kind' => 'text', 'position' => 1]);
        $lead->forceFill(['custom' => [(string) $field->id => 'SW1A 1AA']])->save();
        app(ConnectorPush::class)->enqueue($lead);
        $this->push();

        Http::assertSent(function (HttpRequest $r) use ($lead) {
            $body = $r->body();
            $j = json_decode($body, true);
            $this->assertSame('sha256='.hash_hmac('sha256', $body, 'rws_test_secret'), $r->header('X-Routewise-Signature')[0]);
            $this->assertSame('lead.created', $r->header('X-Routewise-Event')[0]);
            $this->assertSame($lead->uuid, $r->header('X-Routewise-Delivery')[0]);
            $this->assertSame('rws_test_secret', $j['key']);
            $this->assertSame(['id', 'received_at', 'first_name', 'last_name', 'name', 'email', 'phone', 'company', 'job_title', 'country', 'message', 'source', 'score', 'tier', 'owner', 'tags', 'custom', 'routewise_url'], array_keys($j['lead']));
            $this->assertSame($lead->uuid, $j['lead']['id']);
            $this->assertSame(['VIP'], $j['lead']['tags']);
            $this->assertSame(['Postcode' => 'SW1A 1AA'], $j['lead']['custom']);
            $this->assertSame('Emma Anderson', $j['lead']['name']);
            foreach (['workspace_id', 'raw_payload', 'ip', 'crm_contact_id', 'attribution', 'score_breakdown'] as $internal) {
                $this->assertArrayNotHasKey($internal, $j['lead']);
            }

            return true;
        });
        $this->assertSame('sent', ConnectorDelivery::sole()->status);
    }

    public function test_redirects_are_not_followed_except_the_google_script_success_redirect(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/'])]);
        $this->connector('webhook');
        app(ConnectorPush::class)->enqueue($this->lead());
        $this->push();
        $this->assertSame('dead', ConnectorDelivery::sole()->status);
        Http::assertSentCount(1);

        ConnectorDelivery::query()->delete();
        Connector::query()->delete();
        Http::fake(['script.google.com/*' => Http::response('', 302, ['Location' => 'https://script.googleusercontent.com/x'])]);
        $this->connector('webhook', ['url' => 'https://script.google.com/macros/s/AKfy/exec', 'secret' => 's']);
        app(ConnectorPush::class)->enqueue($this->lead('Sam'));
        $this->push();
        $this->assertSame('sent', ConnectorDelivery::sole()->status);
    }

    public function test_the_test_button_reports_what_happened_and_sends_no_lead(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok')]);
        $c = $this->connector('webhook');
        $this->lead();
        $this->actingAs($this->admin)->post("/settings/connectors/{$c->uuid}/test")->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'no lead'));
        Http::assertSent(fn (HttpRequest $r) => $r['event'] === 'routewise.test' && ! isset($r['lead']));
        $this->assertSame(0, ConnectorDelivery::count());

        $this->fake(['hooks.example.com/*' => Http::response('nope', 500)]);
        $this->actingAs($this->admin)->post("/settings/connectors/{$c->uuid}/test")->assertSessionHas('error', fn ($e) => str_contains($e, 'The test failed'));
        $this->assertNotNull($c->fresh()->last_error);
    }

    public function test_hubspot_and_pipedrive_tests_only_read(): void
    {
        Http::fake(['api.hubapi.com/*' => Http::response(['results' => []]), 'api.pipedrive.com/*' => Http::response(['data' => ['name' => 'Dana']])]);
        $h = $this->connector('hubspot');
        $p = $this->connector('pipedrive');
        $this->actingAs($this->admin)->post("/settings/connectors/{$h->uuid}/test")->assertSessionHas('status', fn ($s) => str_contains($s, 'HubSpot'));
        $this->actingAs($this->admin)->post("/settings/connectors/{$p->uuid}/test")->assertSessionHas('status', fn ($s) => str_contains($s, 'as Dana'));
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() !== 'GET');
    }

    public function test_a_new_signing_key_replaces_the_old_one(): void
    {
        $c = $this->connector('webhook');
        $r = $this->actingAs($this->admin)->post("/settings/connectors/{$c->uuid}/rotate")->assertRedirect();
        $this->assertNotSame('rws_test_secret', $c->fresh()->secrets()['secret']);
        $this->assertSame($c->fresh()->secrets()['secret'], $r->getSession()->get('signing_secret'));
        $hub = $this->connector('hubspot');
        $this->actingAs($this->admin)->post("/settings/connectors/{$hub->uuid}/rotate")->assertNotFound();
    }

    // ---- what gets queued

    public function test_a_lead_is_copied_once_per_tool_however_often_it_is_saved(): void
    {
        $this->connector('hubspot');
        $this->connector('webhook');
        $lead = $this->lead();
        $this->assertSame(2, app(ConnectorPush::class)->enqueue($lead));
        $this->assertSame(0, app(ConnectorPush::class)->enqueue($lead));
        $this->assertSame(2, ConnectorDelivery::count());
    }

    public function test_only_saved_leads_that_are_not_erased_are_queued_and_paused_tools_get_nothing(): void
    {
        $this->connector('hubspot');
        $this->connector('webhook', [], ['active' => false]);
        $push = app(ConnectorPush::class);
        $this->assertSame(0, $push->enqueue($this->lead('Held', ['status' => 'held'])));
        $this->assertSame(0, $push->enqueue($this->lead('Dup', ['status' => 'duplicate'])));
        $this->assertSame(0, $push->enqueue($this->lead('Spam', ['status' => 'spam'])));
        $this->assertSame(0, $push->enqueue($this->lead('Routed', ['status' => 'routed'])));
        $this->assertSame(0, $push->enqueue($this->lead('Erased', ['erased_at' => now()])));
        $this->assertSame(1, $push->enqueue($this->lead('Good')), 'only the active tool');
    }

    public function test_a_person_erased_after_queueing_is_never_sent(): void
    {
        Http::fake();
        $this->connector();
        $lead = $this->lead();
        app(ConnectorPush::class)->enqueue($lead);
        $lead->forceFill(['erased_at' => now()])->save();
        $this->push();
        Http::assertNothingSent();
        $this->assertSame('skipped', ConnectorDelivery::sole()->status);
    }

    public function test_a_copy_that_was_already_sent_is_never_sent_twice(): void
    {
        Http::fake(['api.hubapi.com/*' => Http::response(['results' => [['id' => '1']], 'id' => '9'])]);
        $this->connector();
        app(ConnectorPush::class)->enqueue($this->lead());
        $this->push();
        $count = count(Http::recorded());
        $this->push();
        $this->push();
        $this->assertCount($count, Http::recorded());
    }

    public function test_a_paused_tool_leaves_waiting_copies_alone_until_resumed(): void
    {
        Http::fake();
        $c = $this->connector();
        app(ConnectorPush::class)->enqueue($this->lead());
        $c->update(['active' => false]);
        $this->push();
        Http::assertNothingSent();
        $this->assertSame('pending', ConnectorDelivery::sole()->status);
    }

    public function test_the_scheduler_command_delivers_due_copies(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('ok')]);
        $this->connector('webhook');
        app(ConnectorPush::class)->enqueue($this->lead());
        $this->artisan('connectors:deliver')->assertSuccessful();
        $this->assertSame('sent', ConnectorDelivery::sole()->status);
    }

    public function test_saving_a_lead_queues_its_copies_and_a_failure_there_never_breaks_saving(): void
    {
        config(['routewise.crm.driver' => 'mock']);
        $this->connector('hubspot');
        $lead = $this->lead('Routed', ['status' => 'routed']);
        $saved = app(\App\Services\Crm\CrmSyncService::class)->sync($lead);
        $this->assertSame('synced', $saved->status);
        $this->assertSame(1, ConnectorDelivery::count());

        $this->app->bind(ConnectorPush::class, fn () => new class extends ConnectorPush {
            public function enqueue(Lead $lead): int
            {
                throw new \RuntimeException('queue is down');
            }
        });
        $second = app(\App\Services\Crm\CrmSyncService::class)->sync($this->lead('Routed2', ['status' => 'routed']));
        $this->assertSame('synced', $second->status, 'the lead is saved even when queueing fails');
    }

    // ---- copying earlier leads

    public function test_earlier_leads_are_copied_only_after_an_explicit_confirm_and_only_those_not_already_queued(): void
    {
        $c = $this->connector('webhook');
        $queued = $this->lead('Queued');
        ConnectorDelivery::create(['connector_id' => $c->id, 'lead_id' => $queued->id, 'status' => 'sent']);
        $this->lead('Old1');
        $this->lead('Old2');
        $this->lead('Held', ['status' => 'held']);
        $this->lead('Erased', ['erased_at' => now()]);

        $page = $this->actingAs($this->admin)->get("/settings/connectors/{$c->uuid}")->assertOk();
        $this->assertStringContainsString('2 saved leads have not been sent', $page->getContent());

        $this->actingAs($this->admin)->post("/settings/connectors/{$c->uuid}/backfill", [])->assertSessionHasErrors('confirm');
        $this->assertSame(1, ConnectorDelivery::count());
        $this->actingAs($this->admin)->post("/settings/connectors/{$c->uuid}/backfill", ['confirm' => '1'])->assertSessionHas('status', fn ($s) => str_starts_with($s, '2 leads are queued'));
        $this->assertSame(3, ConnectorDelivery::count());
        $this->actingAs($this->admin)->post("/settings/connectors/{$c->uuid}/backfill", ['confirm' => '1'])->assertSessionHas('status', fn ($s) => str_starts_with($s, '0 leads'));
    }

    // ---- the log and removing

    public function test_the_log_page_lists_copies_with_status_and_a_send_again_button_for_stopped_ones(): void
    {
        $c = $this->connector();
        $ok = $this->lead('Okay');
        $bad = $this->lead('Broken');
        ConnectorDelivery::create(['connector_id' => $c->id, 'lead_id' => $ok->id, 'status' => 'sent', 'attempts' => 1, 'delivered_at' => now()]);
        ConnectorDelivery::create(['connector_id' => $c->id, 'lead_id' => $bad->id, 'status' => 'dead', 'attempts' => 5, 'error' => 'HubSpot rejected the credentials (401).']);
        $this->actingAs($this->admin)->get("/settings/connectors/{$c->uuid}/deliveries")->assertOk()->assertSee('Okay Anderson')->assertSee('Broken Anderson')->assertSee('Sent')->assertSee('Needs attention')
            ->assertSee('rejected the credentials')->assertSee('Send again');
    }

    public function test_a_copy_cannot_be_sent_again_through_another_connector_or_when_already_sent(): void
    {
        $a = $this->connector('hubspot');
        $b = $this->connector('pipedrive', [], ['name' => 'PD']);
        $d = ConnectorDelivery::create(['connector_id' => $a->id, 'lead_id' => $this->lead()->id, 'status' => 'dead']);
        $sent = ConnectorDelivery::create(['connector_id' => $a->id, 'lead_id' => $this->lead('Sam')->id, 'status' => 'sent']);
        $this->actingAs($this->admin)->post("/settings/connectors/{$b->uuid}/deliveries/{$d->id}/retry")->assertNotFound();
        $this->actingAs($this->admin)->post("/settings/connectors/{$a->uuid}/deliveries/{$sent->id}/retry")->assertNotFound();
        $this->actingAs($this->admin)->post("/settings/connectors/{$a->uuid}/deliveries/999999/retry")->assertNotFound();
    }

    public function test_removing_a_tool_removes_its_log_but_not_the_leads(): void
    {
        $c = $this->connector();
        $lead = $this->lead();
        ConnectorDelivery::create(['connector_id' => $c->id, 'lead_id' => $lead->id, 'status' => 'sent']);
        $this->actingAs($this->admin)->delete("/settings/connectors/{$c->uuid}")->assertRedirect('/settings/connectors');
        $this->assertSame(0, Connector::count());
        $this->assertSame(0, ConnectorDelivery::count());
        $this->assertNotNull(Lead::find($lead->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'connector.removed']);
    }

    public function test_the_pages_open_and_the_settings_list_links_to_them(): void
    {
        $c = $this->connector();
        $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee('Your other tools');
        $this->actingAs($this->admin)->get('/settings/connectors')->assertOk()->assertSee('Connect a tool')->assertSee('Web address');
        $this->actingAs($this->admin)->get('/settings/connectors/new?kind=hubspot')->assertOk()->assertSee('private app token');
        $this->actingAs($this->admin)->get('/settings/connectors/new?kind=pipedrive')->assertOk()->assertSee('Pipedrive API token');
        $this->actingAs($this->admin)->get('/settings/connectors/new?kind=webhook')->assertOk()->assertSee('Google Sheet');
        $this->actingAs($this->admin)->get('/settings/connectors/new?kind=nope')->assertRedirect('/settings/connectors');
        $this->actingAs($this->admin)->get('/settings/connectors/new')->assertRedirect('/settings/connectors');
    }
}
