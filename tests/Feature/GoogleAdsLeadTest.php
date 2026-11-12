<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Google Ads lead forms: what Google sends, the key check, one lead per Google lead id, and answers that stop pointless retries. */
class GoogleAdsLeadTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private LeadSource $src;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->owner('Ana Agent');
        $this->src = $this->source('ads-leads');
    }

    private function google(array $override = [], ?string $slug = null)
    {
        $body = $override + [
            'lead_id' => 'gl-1001', 'api_version' => '1.0', 'form_id' => 4455, 'campaign_id' => 998877, 'gcl_id' => 'Cj0KCQiA', 'google_key' => $this->src->googleKey(),
            'user_column_data' => [
                ['column_id' => 'FULL_NAME', 'string_value' => 'Imran Qureshi'], ['column_id' => 'EMAIL', 'string_value' => 'imran@example.test'],
                ['column_id' => 'PHONE_NUMBER', 'string_value' => '+971 50 555 0102'], ['column_id' => 'CITY', 'string_value' => 'Dubai'],
                ['column_id' => 'COMPANY_NAME', 'string_value' => 'Qureshi Trading'], ['column_id' => 'CUSTOM_Q1', 'column_name' => 'Which service?', 'string_value' => 'AC repair'],
            ],
        ];

        return $this->postJson('/api/v1/google-ads/'.($slug ?? $this->src->slug), $body);
    }

    public function test_a_google_lead_becomes_a_lead_with_every_answer_and_its_campaign(): void
    {
        $this->google()->assertOk()->assertJsonPath('ok', true);

        $lead = Lead::firstOrFail();
        $this->assertSame('Imran', $lead->first_name);
        $this->assertSame('imran@example.test', $lead->email);
        $this->assertSame('+971 50 555 0102', $lead->phone);
        $this->assertSame('Qureshi Trading', $lead->company);
        $this->assertStringContainsString('Which service?: AC repair', (string) $lead->message);
        $this->assertStringContainsString('City: Dubai', (string) $lead->message);
        $this->assertSame('gl-1001', $lead->external_id);
        $this->assertSame(['utm_source' => 'google', 'utm_medium' => 'lead_form', 'gclid' => 'Cj0KCQiA', 'campaign_id' => '998877', 'form_id' => '4455'], $lead->attribution);
        $this->assertNotNull($this->src->fresh()->last_used_at);
    }

    public function test_the_same_google_lead_is_never_stored_twice(): void
    {
        $this->google()->assertOk();
        $this->google()->assertOk()->assertJsonPath('ok', true);

        $this->assertSame(1, Lead::count());
    }

    public function test_a_wrong_or_missing_key_is_refused_and_remembered(): void
    {
        $this->google(['google_key' => 'wrong'])->assertUnauthorized();
        $this->google(['google_key' => null])->assertUnauthorized();

        $this->assertSame(0, Lead::count());
        $this->assertNull($this->src->fresh()->last_failed_at, 'a stranger with a wrong key must not raise a false alarm');
        $this->assertSame('notice', app(\App\Services\Leads\SourceHealth::class)->status($this->src->fresh())['state']);
    }

    public function test_rotating_the_secret_changes_the_key(): void
    {
        $old = $this->src->googleKey();
        $this->src->setSecret('whsec_brand_new');
        $this->src->save();

        $this->assertNotSame($old, $this->src->fresh()->googleKey());
        $this->google(['google_key' => $old])->assertUnauthorized();
        $this->google(['google_key' => $this->src->fresh()->googleKey()])->assertOk();
    }

    public function test_unknown_sources_bad_bodies_and_odd_answers_do_not_crash(): void
    {
        $this->google([], 'no-such-source')->assertNotFound();
        $this->call('POST', '/api/v1/google-ads/'.$this->src->slug, [], [], [], ['CONTENT_TYPE' => 'application/json'], 'not json')->assertStatus(400);
        $this->call('POST', '/api/v1/google-ads/'.$this->src->slug, [], [], [], ['CONTENT_TYPE' => 'application/json'], '[1,2]')->assertStatus(400);

        $this->google(['lead_id' => ['x'], 'user_column_data' => ['junk', ['column_id' => 'EMAIL', 'string_value' => 'odd@example.test'], ['column_id' => ['x']]]])->assertOk();
        $this->assertSame(1, Lead::count());
    }

    public function test_a_lead_nobody_can_reach_is_answered_ok_so_google_does_not_retry_it_forever(): void
    {
        $r = $this->google(['user_column_data' => [['column_id' => 'FULL_NAME', 'string_value' => 'No Contact']]]);

        $r->assertOk()->assertJsonPath('ok', false);
        $this->assertSame(0, Lead::count());
    }

    public function test_a_paused_source_is_refused_so_google_retries_later(): void
    {
        $this->src->update(['active' => false]);

        $this->google()->assertForbidden();
        $this->assertSame(0, Lead::count());
    }

    public function test_googles_own_test_lead_is_accepted_like_any_other(): void
    {
        $this->google(['is_test' => true, 'lead_id' => 'TEST_LEAD_ID'])->assertOk();

        $this->assertSame(1, Lead::count());
    }
}
