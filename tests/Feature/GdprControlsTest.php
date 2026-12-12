<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ConsentLog;
use App\Models\ContactBlock;
use App\Models\Lead;
use App\Services\Privacy\ConsentLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpHizFlow;
use Tests\TestCase;

/** Consent log, retention of old closed leads, the sub-processor list and the downloadable data processing terms. */
class GdprControlsTest extends TestCase
{
    use RefreshDatabase, SetsUpHizFlow;

    private function lead(array $attrs = []): Lead
    {
        $src = \App\Models\LeadSource::first() ?? $this->source('site-'.Str::random(4));

        return Lead::create($attrs + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $src->id, 'first_name' => 'Mari', 'last_name' => 'Tamm', 'email' => 'mari@example.ee',
            'email_normalized' => 'mari@example.ee', 'consent' => true, 'score' => 10, 'tier' => 'cold', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
    }

    public function test_a_lead_with_consent_is_logged_with_a_fingerprint_and_never_the_address(): void
    {
        $lead = $this->lead();

        $row = ConsentLog::first();
        $this->assertSame('granted', $row->action);
        $this->assertSame($lead->id, $row->lead_id);
        $this->assertSame(ConsentLedger::fingerprint('email:mari@example.ee'), $row->subject);
        $this->assertStringNotContainsString('mari', json_encode($row->getAttributes()));
    }

    public function test_a_lead_that_was_not_asked_is_not_logged_and_a_changed_answer_is(): void
    {
        $lead = $this->lead(['consent' => null]);
        $this->assertSame(0, ConsentLog::count());

        $lead->update(['consent' => false]);
        $this->assertSame(['withdrawn'], ConsentLog::pluck('action')->all());
    }

    public function test_the_do_not_contact_list_is_a_withdrawal(): void
    {
        ContactBlock::create(['kind' => 'email', 'value' => 'mari@example.ee', 'created_at' => now()]);

        $this->assertSame(['withdrawn'], ConsentLog::pluck('action')->all());
        $this->assertSame('do_not_contact', ConsentLog::first()->source);
        $this->assertSame([['action' => 'withdrawn', 'source' => 'do_not_contact']], array_map(fn ($h) => ['action' => $h['action'], 'source' => $h['source']], app(ConsentLedger::class)->historyFor('email:mari@example.ee')));
    }

    public function test_the_consent_log_survives_an_erasure_without_identifying_anyone(): void
    {
        $lead = $this->lead();
        app(\App\Services\Privacy\PersonData::class)->eraseLead($lead, 'test');

        $this->assertSame(1, ConsentLog::count());
        $this->assertNull($lead->fresh()->email);
    }

    public function test_old_closed_leads_are_erased_only_when_a_period_is_set_and_open_or_recent_ones_stay(): void
    {
        $old = $this->lead(['closed_at' => now()->subDays(400), 'closed_reason' => 'lost']);
        $recent = $this->lead(['email' => 'b@example.ee', 'email_normalized' => 'b@example.ee', 'closed_at' => now()->subDays(10), 'closed_reason' => 'lost']);
        $open = $this->lead(['email' => 'c@example.ee', 'email_normalized' => 'c@example.ee']);

        config(['hizflow.retention.lead_days' => null]);
        $this->artisan('privacy:purge-stale-leads')->expectsOutputToContain('off')->assertSuccessful();
        $this->assertSame('mari@example.ee', $old->fresh()->email);

        config(['hizflow.retention.lead_days' => 365]);
        $this->artisan('privacy:purge-stale-leads', ['--dry-run' => true])->expectsOutputToContain('1 closed lead(s) would be erased')->assertSuccessful();
        $this->assertSame('mari@example.ee', $old->fresh()->email);

        $this->artisan('privacy:purge-stale-leads')->expectsOutputToContain('1 closed lead(s) erased')->assertSuccessful();
        $this->assertNull($old->fresh()->email);
        $this->assertNotNull($old->fresh()->erased_at);
        $this->assertSame('b@example.ee', $recent->fresh()->email);
        $this->assertSame('c@example.ee', $open->fresh()->email);
        $this->assertTrue(AuditLog::withoutGlobalScopes()->where('action', 'privacy.retention_erased')->exists());
    }

    public function test_the_retention_period_has_a_floor_of_thirty_days(): void
    {
        putenv('HIZFLOW_LEAD_RETENTION_DAYS=3');
        $_ENV['HIZFLOW_LEAD_RETENTION_DAYS'] = '3';
        $cfg = require base_path('config/hizflow.php');
        putenv('HIZFLOW_LEAD_RETENTION_DAYS');
        unset($_ENV['HIZFLOW_LEAD_RETENTION_DAYS']);

        $this->assertSame(30, $cfg['retention']['lead_days']);
    }

    public function test_the_sub_processor_page_lists_hosting_mail_and_configured_providers(): void
    {
        config(['site.legal.hosting' => 'Render', 'site.legal.hosting_country' => 'Germany', 'site.legal.mail_provider' => 'Resend',
            'site.subprocessors' => [['name' => 'Stripe Payments Europe', 'purpose' => 'Card payments', 'data' => 'Billing details', 'location' => 'EU']]]);

        $this->get('/subprocessors')->assertOk()->assertSee('Render')->assertSee('Germany')->assertSee('Resend')->assertSee('Stripe Payments Europe')
            ->assertSee('/dpa/download', false);
        config(['site.indexable' => true]);
        $this->get('/sitemap.xml')->assertSee('/subprocessors</loc>', false);
    }

    public function test_the_data_processing_terms_download_as_a_standalone_file(): void
    {
        $res = $this->get('/dpa/download')->assertOk();
        $this->assertStringContainsString('attachment; filename=', $res->headers->get('Content-Disposition'));
        $body = $res->getContent();
        $this->assertStringStartsWith('<!doctype html>', $body);
        $this->assertStringContainsString('Our promises', $body);
        $this->assertStringNotContainsString('<header', $body, 'no site header in the file');
    }
}
