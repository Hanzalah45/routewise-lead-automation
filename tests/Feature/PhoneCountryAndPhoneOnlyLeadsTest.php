<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Workspace;
use App\Services\Crm\CrmSyncService;
use App\Services\Leads\LeadNormalizer;
use App\Services\Leads\LeadPipeline;
use App\Support\CallingCodes;
use App\Support\Countries;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Found in the zero-based walkthrough: local phone numbers were read as US numbers, and a lead with only a phone number could not be saved to the CRM. */
class PhoneCountryAndPhoneOnlyLeadsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function inCountry(string $country, callable $do): mixed
    {
        $w = new Workspace(['name' => 'Clinic '.$country, 'country' => $country, 'timezone' => 'UTC']);
        $w->forceFill(['plan' => 'trial', 'status' => 'active'])->save();

        return app(CurrentWorkspace::class)->runAs($w, $do);
    }

    public function test_every_country_the_signup_offers_has_a_calling_code(): void
    {
        $missing = array_values(array_diff(array_keys(Countries::all()), array_keys(CallingCodes::CODES)));
        $this->assertSame([], $missing, 'countries without a calling code: '.implode(',', $missing));
        foreach (CallingCodes::CODES as $code) {
            $this->assertMatchesRegularExpression('/^\d{1,3}$/', $code);
        }
    }

    public function test_a_number_without_a_country_code_is_read_in_the_workspace_country(): void
    {
        $n = app(LeadNormalizer::class);
        $this->assertSame('+923217654321', $this->inCountry('PK', fn () => $n->phoneE164('0321 7654321', null)));
        $this->assertSame('+971501234567', $this->inCountry('AE', fn () => $n->phoneE164('050 123 4567', null)));
        $this->assertSame('+447911123456', $this->inCountry('GB', fn () => $n->phoneE164('07911 123456', null)));
        $this->assertSame('+14155550123', $this->inCountry('US', fn () => $n->phoneE164('(415) 555-0123', null)));
        $this->assertSame('+201001234567', $this->inCountry('EG', fn () => $n->phoneE164('0100 123 4567', null)), 'a country that used to be unsupported');
        $this->assertSame('+2348031234567', $this->inCountry('NG', fn () => $n->phoneE164('0803 123 4567', null)));
    }

    public function test_the_leads_own_country_wins_and_an_international_number_is_never_changed(): void
    {
        $n = app(LeadNormalizer::class);
        $this->assertSame('+447911123456', $this->inCountry('PK', fn () => $n->phoneE164('07911 123456', 'GB')), 'the lead said it is in the UK');
        $this->assertSame('+14155550123', $this->inCountry('PK', fn () => $n->phoneE164('+1 415 555 0123', null)));
        $this->assertSame('+14155550123', $this->inCountry('PK', fn () => $n->phoneE164('001 415 555 0123', null)));
        $this->assertSame('+923001234567', $this->inCountry('PK', fn () => $n->phoneE164('+92 300 1234567', null)));
    }

    public function test_odd_phone_input_gives_nothing_instead_of_a_crash_or_a_guess(): void
    {
        $n = app(LeadNormalizer::class);
        $this->inCountry('PK', function () use ($n) {
            foreach (['', '   ', 'abc', '12', '1234567890123456789', ['x'], null, false] as $raw) {
                $this->assertNull($n->phoneE164($raw, null), json_encode($raw));
            }
        });
    }

    public function test_a_country_given_by_full_name_is_understood_for_every_offered_country(): void
    {
        $out = app(LeadNormalizer::class)->normalise(['name' => 'A B', 'email' => 'a@b.example', 'phone' => '0300 1234567', 'country' => 'Pakistan']);
        $this->assertSame(['PK', '+923001234567'], [$out['country'], $out['phone_e164']]);
        $out = app(LeadNormalizer::class)->normalise(['name' => 'A B', 'email' => 'a@b.example', 'phone' => '0100 123 4567', 'country' => 'Egypt']);
        $this->assertSame(['EG', '+201001234567'], [$out['country'], $out['phone_e164']]);
    }

    public function test_a_phone_only_lead_from_the_website_form_is_saved_to_the_built_in_crm_with_the_right_number(): void
    {
        $this->seedScoring();
        config(['routewise.crm.driver' => 'native']);
        $w = new Workspace(['name' => 'Karachi Dental', 'country' => 'PK', 'timezone' => 'Asia/Karachi']);
        $w->forceFill(['plan' => 'trial', 'status' => 'active'])->save();

        $lead = app(CurrentWorkspace::class)->runAs($w, function () {
            $source = $this->source('karachi-form');
            $lead = app(LeadPipeline::class)->ingest($source, ['name' => 'Liam Johnson', 'phone' => '0321 7654321', 'message' => 'Teeth whitening price?', 'consent' => true]);

            return app(CrmSyncService::class)->sync($lead->refresh());
        });

        $this->assertSame('+923217654321', $lead->phone_e164);
        $this->assertSame('synced', $lead->status, 'last error: '.$lead->last_error);
        $contact = app(CurrentWorkspace::class)->runAs($w, fn () => Contact::where('phone', '+923217654321')->first());
        $this->assertNotNull($contact);
        $this->assertNull($contact->email);
    }

    public function test_the_same_phone_only_person_writing_again_reuses_the_contact(): void
    {
        $this->seedScoring();
        config(['routewise.crm.driver' => 'native']);
        $w = new Workspace(['name' => 'Karachi Dental', 'country' => 'PK', 'timezone' => 'Asia/Karachi']);
        $w->forceFill(['plan' => 'trial', 'status' => 'active'])->save();
        app(CurrentWorkspace::class)->runAs($w, function () {
            $source = $this->source('karachi-form');
            $pipeline = app(LeadPipeline::class);
            $sync = app(CrmSyncService::class);
            $first = $sync->sync($pipeline->ingest($source, ['name' => 'Liam Johnson', 'phone' => '0321 7654321', 'consent' => true])->refresh());
            $this->assertSame('synced', $first->status, (string) $first->last_error);
            $again = $pipeline->ingest($source, ['name' => 'Liam Johnson', 'phone' => '+92 321 7654321', 'message' => 'Again', 'consent' => true])->refresh();
            $this->assertSame('duplicate', $again->status, 'the same number written two ways is the same person');
            $sync->sync($again);
            $this->assertSame(1, Contact::where('phone', '+923217654321')->count());
        });
    }

    public function test_a_lead_with_neither_email_nor_phone_is_still_refused_clearly(): void
    {
        $this->seedScoring();
        $lead = Lead::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Nobody', 'consent' => true, 'score' => 1, 'tier' => 'cold',
            'status' => 'routed', 'received_at' => now(), 'sla_status' => 'pending']);
        $saved = app(CrmSyncService::class)->sync($lead);
        $this->assertSame('dead', $saved->status);
        $this->assertStringContainsString('no email address', $saved->last_error);
    }
}
