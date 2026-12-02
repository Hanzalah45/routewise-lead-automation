<?php

namespace Tests\Feature;

use App\Jobs\FetchMetaLead;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\WebhookDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Facebook and Instagram Lead Ads: the handshake, the signature, fetching the lead with the Page token, and honest failure handling. Meta is faked. */
class MetaLeadTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private LeadSource $src;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.meta.app_secret' => 'appsecret', 'routewise.meta.verify_token' => 'verifyme', 'routewise.meta.graph_url' => 'https://graph.test/v21.0']);
        $this->seedScoring();
        $this->owner('Ana Agent');
        $this->src = $this->source('fb-leads');
        $this->src->forceFill(['meta_page_id' => '1122334455'])->save();
        $this->src->setMetaToken('PAGE-TOKEN-123');
        $this->src->save();
    }

    private function notice(string $leadgenId = 'lg-9001', string $page = '1122334455', ?string $signature = null)
    {
        $body = json_encode(['object' => 'page', 'entry' => [['id' => $page, 'time' => time(), 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => $leadgenId, 'page_id' => $page, 'form_id' => '777', 'ad_id' => 'ad-5', 'created_time' => time()]]]]]]);

        return $this->call('POST', '/api/v1/meta/leads', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature ?? 'sha256='.hash_hmac('sha256', $body, 'appsecret')], $body);
    }

    private function fakeLead(array $fields = null, int $status = 200, array $error = []): void
    {
        Http::fake(['graph.test/*' => $status === 200
            ? Http::response(['field_data' => $fields ?? [
                ['name' => 'full_name', 'values' => ['Sara Johnson']], ['name' => 'email', 'values' => ['sara@example.test']], ['name' => 'phone_number', 'values' => ['+44 7700 900123']],
                ['name' => 'what_service_do_you_need', 'values' => ['Boiler repair']],
            ], 'ad_id' => 'ad-5', 'form_id' => '777', 'campaign_id' => 'camp-3'])
            : Http::response(['error' => $error], $status)]);
    }

    public function test_the_handshake_answers_only_with_the_right_token_and_is_off_without_one(): void
    {
        $this->get('/api/v1/meta/leads?hub_mode=subscribe&hub_verify_token=verifyme&hub_challenge=abc123')->assertOk()->assertSee('abc123');
        $this->get('/api/v1/meta/leads?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=abc123')->assertForbidden();

        config(['routewise.meta.verify_token' => null, 'routewise.meta.app_secret' => null]);
        $this->get('/api/v1/meta/leads?hub_mode=subscribe&hub_verify_token=&hub_challenge=x')->assertNotFound();
        $this->call('POST', '/api/v1/meta/leads', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertNotFound();
    }

    public function test_a_notice_with_a_wrong_signature_is_refused_and_fetches_nothing(): void
    {
        Http::fake();

        $this->notice('lg-1', '1122334455', 'sha256=deadbeef')->assertUnauthorized();

        Http::assertNothingSent();
        $this->assertSame(0, Lead::count());
    }

    public function test_a_new_lead_is_fetched_with_the_page_token_and_stored_with_its_ad(): void
    {
        $this->fakeLead();

        $this->notice()->assertOk()->assertJsonPath('handled', 1);

        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://graph.test/v21.0/lg-9001') && $r['access_token'] === 'PAGE-TOKEN-123');
        $lead = Lead::firstOrFail();
        $this->assertSame('Sara', $lead->first_name);
        $this->assertSame('sara@example.test', $lead->email);
        $this->assertSame('+44 7700 900123', $lead->phone);
        $this->assertStringContainsString('What Service Do You Need: Boiler repair', (string) $lead->message);
        $this->assertSame('meta-lg-9001', $lead->external_id);
        $this->assertSame(['utm_source' => 'facebook', 'utm_medium' => 'lead_form', 'campaign_id' => 'camp-3', 'ad_id' => 'ad-5', 'form_id' => '777'], $lead->attribution);
        $this->assertSame('meta_accepted', WebhookDelivery::latest('id')->first()->outcome);
    }

    public function test_the_same_notice_twice_makes_one_lead(): void
    {
        $this->fakeLead();

        $this->notice()->assertOk();
        $this->notice()->assertOk();

        $this->assertSame(1, Lead::count());
    }

    public function test_a_notice_for_a_page_nobody_connected_is_dropped(): void
    {
        Http::fake();

        $this->notice('lg-2', '999')->assertOk()->assertJsonPath('handled', 0);

        Http::assertNothingSent();
        $this->assertSame(0, Lead::count());
    }

    public function test_an_expired_token_is_told_to_the_owner_not_retried_and_never_shows_the_token(): void
    {
        $this->fakeLead(null, 400, ['code' => 190, 'message' => 'Error validating access token: Session has expired. access_token=PAGE-TOKEN-123']);
        Queue::fake();

        $this->notice()->assertOk();

        Queue::assertNothingPushed();
        $this->assertSame(0, Lead::count());
        $this->assertNotNull($this->src->fresh()->last_failed_at);
        $d = WebhookDelivery::latest('id')->first();
        $this->assertSame('meta_fetch_failed', $d->outcome);
        $this->assertStringContainsString('expired', $d->error);
        $this->assertStringNotContainsString('PAGE-TOKEN-123', (string) $d->error);
    }

    public function test_when_meta_is_busy_the_lead_is_tried_again_later_and_not_lost(): void
    {
        $this->fakeLead(null, 503, ['code' => 2, 'message' => 'Service temporarily unavailable']);
        Queue::fake();

        $this->notice()->assertOk();

        Queue::assertPushed(FetchMetaLead::class);
        $this->assertSame('meta_retry', WebhookDelivery::latest('id')->first()->outcome);

        Http::swap(new \Illuminate\Http\Client\Factory);   // Meta is back: a fresh fake that answers properly
        $this->fakeLead();
        (new FetchMetaLead($this->src->id, ['leadgen_id' => 'lg-9001', 'page_id' => '1122334455'], '{}'))->handle(app(\App\Services\Leads\Meta\MetaLeadProcessor::class));
        $this->assertSame(1, Lead::count());
    }

    public function test_a_page_without_a_saved_token_is_reported_as_needing_a_connection(): void
    {
        $this->src->forceFill(['meta_token' => null])->save();
        Http::fake();

        $this->notice()->assertOk();

        Http::assertNothingSent();
        $this->assertSame('meta_needs_connection', WebhookDelivery::latest('id')->first()->outcome);
        $this->assertNotNull($this->src->fresh()->last_failed_at);
    }

    public function test_odd_notices_never_crash(): void
    {
        $body = json_encode(['entry' => ['junk', ['id' => '1122334455', 'changes' => ['x', ['field' => 'leadgen'], ['field' => 'leadgen', 'value' => 'text'], ['field' => 'feed', 'value' => []]]]]]);
        $sig = 'sha256='.hash_hmac('sha256', $body, 'appsecret');

        $this->call('POST', '/api/v1/meta/leads', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $sig], $body)->assertOk();
    }
}
