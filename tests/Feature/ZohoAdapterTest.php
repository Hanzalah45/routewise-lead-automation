<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Owner;
use App\Services\Crm\CrmGateway;
use App\Services\Crm\CrmPermanentException;
use App\Services\Crm\CrmSyncService;
use App\Services\Crm\CrmTransientException;
use App\Services\Crm\ZohoGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/**
 * Written from Zoho's public API documentation and tested against FAKED responses.
 * Nothing in this file proves the adapter works against a live Zoho CRM account.
 */
class ZohoAdapterTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        Cache::flush();
    }

    private function zoho(): ZohoGateway
    {
        return new ZohoGateway('cid', 'csecret', 'rtoken', 'https://www.zohoapis.test', 'https://accounts.zoho.test', 'Qualification');
    }

    private function lead(): Lead
    {
        $this->owner('Dan Cole', 'DE');
        Owner::first()->update(['crm_owner_id' => '4150868000000123']);
        $this->webhook($this->source(), $this->goodLead())->assertCreated();

        return Lead::firstOrFail()->load('owner', 'source');
    }

    private function token(string $value = 'at-1'): array
    {
        return ['accounts.zoho.test/oauth/v2/token' => Http::response(['access_token' => $value, 'expires_in' => 3600])];
    }

    public function test_the_driver_setting_builds_the_zoho_adapter(): void
    {
        config(['routewise.crm.driver' => 'zoho', 'routewise.crm.zoho.client_id' => 'a', 'routewise.crm.zoho.client_secret' => 'b', 'routewise.crm.zoho.refresh_token' => 'c']);

        $this->assertInstanceOf(ZohoGateway::class, app(CrmGateway::class));
    }

    public function test_the_contact_is_upserted_on_email_with_the_documented_body_and_an_oauth_header(): void
    {
        $lead = $this->lead();
        Http::fake($this->token() + ['www.zohoapis.test/*' => Http::response(['data' => [['code' => 'SUCCESS', 'status' => 'success', 'action' => 'insert', 'details' => ['id' => '5001']]]], 201)]);

        $id = $this->zoho()->upsertContact($lead);

        $this->assertSame('5001', $id);
        Http::assertSent(function (Request $r) {
            return str_ends_with($r->url(), '/oauth/v2/token')
                && $r['grant_type'] === 'refresh_token' && $r['client_id'] === 'cid' && $r['client_secret'] === 'csecret' && $r['refresh_token'] === 'rtoken';
        });
        Http::assertSent(function (Request $r) use ($lead) {
            if ($r->url() !== 'https://www.zohoapis.test/crm/v6/Contacts/upsert') {
                return false;
            }
            $row = $r['data'][0];

            return $r->hasHeader('Authorization', 'Zoho-oauthtoken at-1')
                && $r['duplicate_check_fields'] === ['Email']
                && $row['First_Name'] === 'Elena' && $row['Last_Name'] === 'Fischer' && $row['Email'] === $lead->email
                && $row['Phone'] === $lead->phone_e164 && $row['Title'] === 'Head of Operations' && $row['Owner'] === ['id' => '4150868000000123']
                && str_contains($row['Description'], 'Company: Northbeam Logistics') && str_contains($row['Description'], $lead->uuid);
        });
    }

    public function test_the_deal_carries_the_contact_stage_and_owner(): void
    {
        $lead = $this->lead();
        Http::fake($this->token() + ['www.zohoapis.test/*' => Http::response(['data' => [['status' => 'success', 'details' => ['id' => '7001']]]], 201)]);

        $this->assertSame('7001', $this->zoho()->createDeal($lead, '5001'));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://www.zohoapis.test/crm/v6/Deals'
            && $r['data'][0]['Deal_Name'] === 'Northbeam Logistics - inbound lead' && $r['data'][0]['Stage'] === 'Qualification'
            && $r['data'][0]['Contact_Name'] === ['id' => '5001'] && $r['data'][0]['Owner'] === ['id' => '4150868000000123']);
    }

    public function test_a_contact_without_a_last_name_still_gets_the_mandatory_field(): void
    {
        $lead = $this->lead();
        $lead->forceFill(['first_name' => null, 'last_name' => null, 'email' => 'sam.rivera@acme.example']);
        Http::fake($this->token() + ['www.zohoapis.test/*' => Http::response(['data' => [['status' => 'success', 'details' => ['id' => '1']]]])]);

        $this->zoho()->upsertContact($lead);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'Contacts/upsert') && $r['data'][0]['Last_Name'] === 'sam.rivera' && ! isset($r['data'][0]['First_Name']));
    }

    public function test_a_non_numeric_crm_owner_id_is_not_sent(): void
    {
        $lead = $this->lead();
        Owner::first()->update(['crm_owner_id' => 'own_dan']);
        Http::fake($this->token() + ['www.zohoapis.test/*' => Http::response(['data' => [['status' => 'success', 'details' => ['id' => '1']]]])]);

        $this->zoho()->upsertContact($lead->refresh()->load('owner', 'source'));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'Contacts/upsert') && ! isset($r['data'][0]['Owner']));
    }

    public function test_the_access_token_is_cached_between_calls(): void
    {
        $lead = $this->lead();
        Http::fake($this->token() + ['www.zohoapis.test/*' => Http::response(['data' => [['status' => 'success', 'details' => ['id' => '1']]]])]);

        $zoho = $this->zoho();
        $zoho->upsertContact($lead);
        $zoho->createDeal($lead, '1');

        Http::assertSentCount(3);   // one token request, two API calls
    }

    public function test_one_401_fetches_a_fresh_token_and_retries_once(): void
    {
        $lead = $this->lead();
        Http::fakeSequence('accounts.zoho.test/*')->push(['access_token' => 'old', 'expires_in' => 3600])->push(['access_token' => 'new', 'expires_in' => 3600]);
        Http::fakeSequence('www.zohoapis.test/*')
            ->push(['code' => 'INVALID_TOKEN', 'message' => 'invalid oauth token', 'status' => 'error'], 401)
            ->push(['data' => [['status' => 'success', 'details' => ['id' => '5002']]]], 200);

        $this->assertSame('5002', $this->zoho()->upsertContact($lead));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'Contacts/upsert') && $r->hasHeader('Authorization', 'Zoho-oauthtoken new'));
    }

    public function test_a_second_401_is_a_permanent_credentials_error(): void
    {
        $lead = $this->lead();
        Http::fake($this->token() + ['www.zohoapis.test/*' => Http::response(['code' => 'INVALID_TOKEN', 'message' => 'bad', 'status' => 'error'], 401)]);

        try {
            $this->zoho()->upsertContact($lead);
            $this->fail('should throw');
        } catch (CrmPermanentException $e) {
            $this->assertSame(401, $e->status);
            $this->assertStringContainsString('credentials', $e->getMessage());
        }
    }

    public function test_a_per_record_error_inside_a_200_answer_is_a_permanent_failure(): void
    {
        $lead = $this->lead();
        Http::fake($this->token() + ['www.zohoapis.test/*' => Http::response(['data' => [['code' => 'INVALID_DATA', 'status' => 'error', 'message' => 'invalid data', 'details' => ['api_name' => 'Email']]]], 200)]);

        try {
            $this->zoho()->upsertContact($lead);
            $this->fail('should throw');
        } catch (CrmPermanentException $e) {
            $this->assertStringContainsString('INVALID_DATA', $e->getMessage());
        }
    }

    public function test_rate_limit_and_server_errors_are_transient_and_other_4xx_are_permanent(): void
    {
        $lead = $this->lead();
        foreach ([[429, CrmTransientException::class], [503, CrmTransientException::class], [400, CrmPermanentException::class]] as [$status, $class]) {
            Http::swap(new \Illuminate\Http\Client\Factory());
            Cache::flush();
            Http::fake($this->token() + ['www.zohoapis.test/*' => Http::response(['message' => 'x'], $status, $status === 429 ? ['Retry-After' => '9'] : [])]);
            try {
                $this->zoho()->upsertContact($lead);
                $this->fail("HTTP {$status} should throw");
            } catch (\Throwable $e) {
                $this->assertInstanceOf($class, $e, "HTTP {$status}");
                if ($status === 429) {
                    $this->assertSame(9, $e->retryAfter);
                }
            }
        }
    }

    public function test_a_bad_refresh_token_is_permanent_and_a_token_outage_is_transient(): void
    {
        $lead = $this->lead();

        Http::fake(['accounts.zoho.test/*' => Http::response(['error' => 'invalid_code'], 200)]);
        try {
            $this->zoho()->upsertContact($lead);
            $this->fail('should throw');
        } catch (CrmPermanentException $e) {
            $this->assertStringContainsString('invalid_code', $e->getMessage());
        }

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['accounts.zoho.test/*' => Http::response('', 503)]);
        $this->expectException(CrmTransientException::class);
        $this->zoho()->upsertContact($lead);
    }

    public function test_the_whole_pipeline_works_through_the_zoho_adapter(): void
    {
        config(['routewise.crm.driver' => 'zoho', 'routewise.crm.zoho.client_id' => 'cid', 'routewise.crm.zoho.client_secret' => 's', 'routewise.crm.zoho.refresh_token' => 'r',
            'routewise.crm.zoho.api_url' => 'https://www.zohoapis.test', 'routewise.crm.zoho.accounts_url' => 'https://accounts.zoho.test']);
        $this->owner('Sam Ortega');
        Http::fake($this->token() + ['www.zohoapis.test/crm/v6/Contacts/upsert' => Http::response(['data' => [['status' => 'success', 'details' => ['id' => '5001']]]], 201),
            'www.zohoapis.test/crm/v6/Deals' => Http::response(['data' => [['status' => 'success', 'details' => ['id' => '7001']]]], 201)]);

        $this->webhook($this->source(), $this->goodLead())->assertCreated()->assertJsonPath('status', 'synced');

        $lead = Lead::firstOrFail();
        $this->assertSame(['5001', '7001'], [$lead->crm_contact_id, $lead->crm_deal_id]);
        $this->assertInstanceOf(CrmSyncService::class, app(CrmSyncService::class));
    }
}
