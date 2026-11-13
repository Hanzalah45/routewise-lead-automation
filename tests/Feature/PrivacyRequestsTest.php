<?php

namespace Tests\Feature;

use App\Exceptions\RuleViolation;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\MockCrmContact;
use App\Models\Owner;
use App\Models\TrashItem;
use App\Models\User;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Services\Privacy\PersonData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** A person asks to see or delete their data: found by email or phone, handed over, or erased without breaking the owner's numbers. */
class PrivacyRequestsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private Lead $lead;
    private Contact $contact;
    private $pipeline;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        $this->lead = $this->makeLead();
        $this->contact = Contact::create(['first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@bright.example', 'phone' => '+1 (415) 555-0123']);
    }

    private function makeLead(array $o = []): Lead
    {
        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@bright.example',
            'email_normalized' => 'priya@bright.example', 'phone' => '+1 415 555 0123', 'phone_e164' => '+14155550123', 'company' => 'Bright Dental', 'job_title' => 'Owner', 'message' => 'Please call me about implants, my mother has diabetes.',
            'raw_payload' => ['email' => 'priya@bright.example', 'message' => 'secret words'], 'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now()->subDay(),
            'sla_status' => 'met', 'first_response_at' => now()->subHours(23), 'attribution' => ['utm_campaign' => 'spring', 'gclid' => 'abc123', 'page_url' => 'https://x.example/?email=priya@bright.example', 'referrer' => 'https://g.example'],
            'ai' => ['intent' => 'buying', 'summary' => 'Priya wants implants'], 'last_error' => 'failed for priya@bright.example']);
    }

    /** Everything a typical lead and contact carry, so erasing has something to remove everywhere. */
    private function fill(): void
    {
        $l = $this->lead;
        $l->record('note', 'Priya mentioned her mother is ill', ['by' => 'Sam']);
        DB::table('messages')->insert(['lead_id' => $l->id, 'workspace_id' => $this->workspace->id, 'direction' => 'in', 'channel' => 'email', 'kind' => 'text', 'body' => 'Hello, it is Priya', 'subject' => 'Implants', 'reply_to' => 'priya@bright.example', 'status' => 'received', 'sender' => 'Priya Nair', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('follow_ups')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $l->id, 'kind' => 'call', 'due_at' => now()->addDay(), 'note' => 'Call Priya about implants', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('meetings')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $l->id, 'title' => 'Consult with Priya', 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'location' => 'Her home', 'notes' => 'Ill mother', 'status' => 'scheduled', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('call_records')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $l->id, 'provider' => 'zoom', 'provider_call_id' => 'c1', 'direction' => 'inbound', 'from_number' => '+14155550123', 'to_number' => '+442071234567',
            'status' => 'ended', 'transcript' => 'Priya: my mother is ill', 'summary' => 'Priya asked about implants', 'review_note' => 'Priya was upset', 'recording_ref' => 'rec-1', 'has_recording' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('outbox_messages')->insert(['workspace_id' => $this->workspace->id, 'lead_id' => $l->id, 'channel' => 'email', 'recipient' => 'priya@bright.example', 'subject' => 'Hello Priya', 'body' => 'Thanks Priya', 'status' => 'sent', 'created_at' => now()]);
        DB::table('call_intents')->insert(['workspace_id' => $this->workspace->id, 'lead_id' => $l->id, 'user_id' => $this->admin->id, 'number' => '+14155550123', 'created_at' => now()]);
        DB::table('crm_sync_attempts')->insert(['lead_id' => $l->id, 'attempt' => 1, 'outcome' => 'failed', 'error' => 'bad email priya@bright.example', 'created_at' => now()]);

        // The person was deleted once (a copy sits in the trash) and added again later, so a live record and a trashed one both exist.
        app(\App\Services\Crm\Trash::class)->put($this->contact, $this->admin);
        $this->contact->delete();
        $this->contact = Contact::create(['first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@bright.example', 'phone' => '+1 (415) 555-0123']);

        $co = Company::create(['name' => 'Bright Dental']);
        $this->contact->update(['company_id' => $co->id]);
        $stage = $this->pipeline->stages()->orderBy('position')->first();
        $deal = Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $stage->id, 'name' => 'Priya Nair - implants', 'contact_id' => $this->contact->id, 'company_id' => $co->id, 'amount_cents' => 900000, 'currency' => 'USD', 'status' => 'open']);
        Activity::create(['contact_id' => $this->contact->id, 'kind' => 'note', 'body' => 'Priya likes morning slots']);
        Activity::create(['contact_id' => $this->contact->id, 'deal_id' => $deal->id, 'kind' => 'note', 'body' => 'Priya wants a payment plan']);
        MockCrmContact::create(['external_id' => 'm1', 'email' => 'PRIYA@bright.example', 'first_name' => 'Priya', 'last_name' => 'Nair']);
        DB::table('unmatched_messages')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'channel' => 'email', 'from_address' => 'Priya@Bright.example', 'subject' => 'Hi', 'body' => 'Hello from Priya', 'state' => 'new', 'match_state' => 'none', 'received_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        AuditLog::record('crm.contact_deleted', $this->admin, null, ['name' => 'Priya Nair']);
    }

    private function search(string $q, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->get('/settings/privacy?q='.urlencode($q));
    }

    // ---- who may use it, and the input

    public function test_only_admins_and_owners_can_open_download_or_erase(): void
    {
        foreach ([User::factory()->manager()->create(), User::factory()->agent()->create(), User::factory()->viewer()->create()] as $u) {
            $this->actingAs($u)->get('/settings/privacy')->assertForbidden();
            $this->actingAs($u)->get('/settings/privacy/download?q=priya@bright.example')->assertForbidden();
            $this->actingAs($u)->post('/settings/privacy/erase', ['q' => 'priya@bright.example', 'confirm' => 'ERASE'])->assertForbidden();
        }
        $this->assertNotNull($this->lead->fresh()->email);
        $this->actingAs($this->admin)->get('/settings/privacy')->assertOk()->assertSee('No privacy requests handled yet');
        $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee('Privacy requests');
    }

    public function test_the_search_understands_emails_and_phone_numbers_in_any_format_and_refuses_junk(): void
    {
        $p = app(PersonData::class);
        $this->assertSame('priya@bright.example', $p->parse('  Priya@Bright.Example ')['email']);
        foreach (['+1 (415) 555-0123', '14155550123', '+14155550123', '1-415-555-0123'] as $format) {
            $this->assertContains('+14155550123', $p->parse($format)['phones'], $format);
        }
        foreach (['', '   ', 'abc', '12345', '1234567890123456', 'a@b', 'priya@', '@x.example', '<script>alert(1)</script>', 'priya@bright.example; drop table leads', '+1 415 555 01 23 ext 5'] as $bad) {
            try {
                $p->parse($bad);
                $this->fail("should refuse: {$bad}");
            } catch (RuleViolation $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        $this->search('not a thing')->assertOk()->assertSee('Type an email address');
        $this->search('<b>x</b>@y')->assertOk()->assertDontSee('<b>x</b>', false);
        $this->search('nobody@nowhere.example')->assertOk()->assertSee('Nothing is held about')->assertDontSee('Erase their data…');
    }

    public function test_it_finds_everything_held_about_the_person_and_nothing_about_others(): void
    {
        $this->fill();
        $this->makeLead(['first_name' => 'Zed', 'last_name' => 'Other', 'email' => 'zed@other.example', 'email_normalized' => 'zed@other.example', 'phone' => '+44 7000 000001', 'phone_e164' => '+447000000001']);
        $other = $this->makeWorkspace('Other customer');
        $this->inWorkspace($other, fn () => Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('other-src')->id, 'first_name' => 'Priya', 'last_name' => 'Nair', 'email_normalized' => 'priya@bright.example', 'received_at' => now(), 'status' => 'synced']));

        $keys = ['leads', 'contacts', 'messages', 'events', 'follow_ups', 'meetings', 'calls', 'notes', 'deals', 'unmatched', 'in_trash', 'demo_crm'];
        foreach (['priya@bright.example', 'PRIYA@BRIGHT.EXAMPLE'] as $q) {
            $c = app(PersonData::class)->find(app(PersonData::class)->parse($q))['counts'];
            $this->assertSame([1, 1, 1, 1, 1, 1, 1, 2, 1, 1, 1, 1], array_map(fn ($k) => $c[$k], $keys), $q);
        }
        // by phone: the lead, the contact (any way the number was typed) and the trash copy; the demo contact and the unmatched email carry no number
        $c = app(PersonData::class)->find(app(PersonData::class)->parse('+1 415 555 0123'))['counts'];
        $this->assertSame([1, 1, 1, 1, 1, 1, 1, 2, 1, 0, 1, 0], array_map(fn ($k) => $c[$k], $keys));
        $this->search('priya@bright.example')->assertOk()->assertSeeText('Held about priya@bright.example')->assertSee('Download their data')->assertSee('Erase their data…')->assertDontSee('Zed Other');
    }

    // ---- download

    public function test_the_download_contains_their_data_only_has_no_internal_ids_and_is_logged_without_the_email(): void
    {
        $this->fill();
        $this->makeLead(['first_name' => 'Zed', 'last_name' => 'Other', 'email' => 'zed@other.example', 'email_normalized' => 'zed@other.example', 'phone' => '+44 7000 000001', 'phone_e164' => '+447000000001']);

        $r = $this->actingAs($this->admin)->get('/settings/privacy/download?q=priya@bright.example')->assertOk();
        $this->assertStringContainsString('attachment; filename="their-data-', $r->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertStringContainsString('application/json', $r->headers->get('Content-Type'));
        $data = json_decode($r->getContent(), true);
        $this->assertSame('Priya Nair', $data['leads'][0]['name']);
        $this->assertSame('Please call me about implants, my mother has diabetes.', $data['leads'][0]['what_they_wrote']);
        $this->assertSame('Hello, it is Priya', $data['messages'][0]['body']);
        $this->assertSame('Priya: my mother is ill', $data['calls'][0]['transcript']);
        $this->assertEqualsCanonicalizing(['Priya likes morning slots', 'Priya wants a payment plan'], collect($data['notes_on_contacts'])->pluck('body')->all());
        $this->assertStringNotContainsString('zed@other.example', $r->getContent());
        $this->assertStringNotContainsString('workspace_id', $r->getContent());
        $this->assertStringNotContainsString('"id"', $r->getContent());

        $log = AuditLog::where('action', 'privacy.exported')->firstOrFail();
        $this->assertNotEmpty($log->meta['fingerprint']);
        $this->assertStringNotContainsString('priya', json_encode($log->meta));
    }

    public function test_downloading_for_nobody_or_a_bad_address_explains_instead_of_crashing(): void
    {
        $this->actingAs($this->admin)->get('/settings/privacy/download?q=nobody@nowhere.example')->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'Nothing is held'));
        $this->actingAs($this->admin)->get('/settings/privacy/download?q=%00%00')->assertRedirect()->assertSessionHas('error');
        $this->actingAs($this->admin)->get('/settings/privacy/download')->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, AuditLog::where('action', 'privacy.exported')->count());
    }

    // ---- erase

    private function erase(string $q = 'priya@bright.example', string $confirm = 'ERASE', array $extra = [])
    {
        return $this->actingAs($this->admin)->post('/settings/privacy/erase', ['q' => $q, 'confirm' => $confirm] + $extra);
    }

    public function test_without_the_exact_confirmation_nothing_is_erased(): void
    {
        $this->fill();
        foreach (['', 'erase', 'yes', 'ERASEE', 'Erase', 'ERASE NOW'] as $wrong) {
            $this->erase('priya@bright.example', $wrong)->assertSessionMissing('status');
            $this->assertSame('priya@bright.example', $this->lead->fresh()->email, "confirm=[{$wrong}]");
            $this->assertSame(1, Contact::where('email', 'priya@bright.example')->count(), "confirm=[{$wrong}]");
        }
        $this->assertSame(0, AuditLog::where('action', 'privacy.erased')->count());
        $this->assertSame(1, TrashItem::count());
    }

    public function test_erasing_removes_what_identifies_them_everywhere_and_keeps_the_numbers_true(): void
    {
        $this->fill();
        $bystander = $this->makeLead(['first_name' => 'Zed', 'last_name' => 'Other', 'email' => 'zed@other.example', 'email_normalized' => 'zed@other.example', 'phone' => '+44 7000 000001', 'phone_e164' => '+447000000001']);
        $other = $this->makeWorkspace('Other customer');
        $theirs = $this->inWorkspace($other, fn () => Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('other-src')->id, 'first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'priya@bright.example', 'email_normalized' => 'priya@bright.example', 'received_at' => now(), 'status' => 'synced']));
        $leadCount = Lead::count();
        $slaBefore = $this->lead->only(['received_at', 'first_response_at', 'sla_status', 'tier', 'score', 'status']);

        $this->erase('priya@bright.example', 'ERASE', ['reference' => 'Ticket 4411'])->assertRedirect('/settings/privacy')->assertSessionHas('status', fn ($m) => str_starts_with($m, 'Erased.'));

        // the lead stays, the person goes
        $this->assertSame($leadCount, Lead::count(), 'the lead row stays, so counts stay true');
        $l = $this->lead->fresh();
        $this->assertSame(['Erased', 'person'], [$l->first_name, $l->last_name]);
        foreach (['email', 'phone', 'company', 'job_title', 'message', 'email_normalized', 'phone_e164', 'raw_payload', 'ai', 'last_error'] as $col) {
            $this->assertNull($l->getRawOriginal($col), $col);
        }
        $this->assertNotNull($l->erased_at);
        $this->assertSame(['utm_campaign' => 'spring'], $l->attribution, 'campaign kept, click id, page and referrer gone');
        $this->assertEquals($slaBefore, $l->only(['received_at', 'first_response_at', 'sla_status', 'tier', 'score', 'status']), 'reply times and tiers are untouched');

        // everything around the lead
        $this->assertSame(['Details erased.', 'Personal data erased on request. Counts and reply times are kept.'], DB::table('lead_events')->where('lead_id', $l->id)->orderBy('id')->pluck('message')->all());
        $m = DB::table('messages')->where('lead_id', $l->id)->first();
        $this->assertSame(['[erased]', null, null, 'Erased person'], [$m->body, $m->subject, $m->reply_to, $m->sender]);
        $this->assertSame('in', $m->direction);
        $this->assertNull(DB::table('follow_ups')->where('lead_id', $l->id)->value('note'));
        $mt = DB::table('meetings')->where('lead_id', $l->id)->first();
        $this->assertSame(['Meeting', null, null], [$mt->title, $mt->notes, $mt->location]);
        $call = DB::table('call_records')->where('lead_id', $l->id)->first();
        $this->assertSame([null, null, null, null, null, null, 0], [$call->from_number, $call->to_number, $call->transcript, $call->summary, $call->review_note, $call->recording_ref, (int) $call->has_recording]);
        $o = DB::table('outbox_messages')->where('lead_id', $l->id)->first();
        $this->assertSame(['[erased]', '[erased]', '[erased]'], [$o->recipient, $o->subject, $o->body]);
        $this->assertSame('[erased]', DB::table('call_intents')->where('lead_id', $l->id)->value('number'));
        $this->assertNull(DB::table('crm_sync_attempts')->where('lead_id', $l->id)->value('error'));

        // contacts, deals, demo CRM, unmatched, trash, audit trail
        $this->assertSame(0, Contact::where('email', 'priya@bright.example')->count());
        $this->assertSame(0, DB::table('contacts')->whereRaw('lower(email) = ?', ['priya@bright.example'])->count());
        $deal = Deal::firstOrFail();
        $this->assertSame(['Deal (details erased)', null], [$deal->name, $deal->contact_id]);
        $this->assertSame(['[erased]'], Activity::where('deal_id', $deal->id)->pluck('body')->all());
        $this->assertSame(0, Activity::whereNull('deal_id')->where('body', 'like', '%Priya%')->count());
        $this->assertSame(0, MockCrmContact::count());
        $this->assertSame(0, DB::table('unmatched_messages')->count());
        $this->assertSame(0, TrashItem::count());
        $this->assertSame('[erased]', AuditLog::where('action', 'crm.contact_deleted')->firstOrFail()->meta['name']);

        // nobody else touched
        $this->assertSame('Zed', $bystander->fresh()->first_name);
        $this->assertSame('zed@other.example', $bystander->fresh()->email);
        $this->inWorkspace($other, fn () => $this->assertSame('priya@bright.example', Lead::firstOrFail()->email));

        // the trail keeps a fingerprint, never the person
        $log = AuditLog::where('action', 'privacy.erased')->firstOrFail();
        $this->assertSame('Ticket 4411', $log->meta['reference']);
        $this->assertSame(12, strlen($log->meta['fingerprint']));
        $this->assertStringNotContainsStringIgnoringCase('priya', json_encode($log->meta));
        $this->assertStringNotContainsString('bright.example', json_encode($log->meta));

        // and the page confirms, once, and shows the request without the details
        $this->actingAs($this->admin)->get('/settings/privacy')->assertOk()->assertSee('Erased a person')->assertSee('Ticket 4411')->assertDontSee('priya@bright.example');
    }

    public function test_a_second_erase_for_the_same_person_says_nothing_is_left(): void
    {
        $this->fill();
        $this->erase()->assertSessionHas('status');
        $this->erase()->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'Nothing is held'));
        $this->assertSame(1, AuditLog::where('action', 'privacy.erased')->count());
    }

    public function test_erasing_by_phone_number_works_and_a_team_members_address_is_refused(): void
    {
        $this->erase('1 (415) 555-0123')->assertSessionHas('status');
        $this->assertNull($this->lead->fresh()->phone_e164);

        $mia = User::factory()->agent()->create(['name' => 'Mia Member', 'email' => 'mia@team.example']);
        $this->makeLead(['email' => 'mia@team.example', 'email_normalized' => 'mia@team.example', 'phone' => null, 'phone_e164' => null]);
        $this->erase('mia@team.example')->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'member of your team'));
        $this->assertSame('mia@team.example', Lead::where('email_normalized', 'mia@team.example')->firstOrFail()->email);
        $this->search('mia@team.example')->assertOk()->assertSee('member of your team')->assertDontSee('Erase their data…');
    }

    public function test_bad_erase_requests_never_crash(): void
    {
        $this->actingAs($this->admin)->post('/settings/privacy/erase', [])->assertSessionHasErrors(['q', 'confirm']);
        $this->actingAs($this->admin)->post('/settings/privacy/erase', ['q' => ['x'], 'confirm' => ['y']])->assertSessionHasErrors();
        $this->erase('nonsense')->assertRedirect('/settings/privacy')->assertSessionHas('error');
        $this->erase('nobody@nowhere.example')->assertRedirect()->assertSessionHas('error');
        $this->erase('priya@bright.example', 'ERASE', ['reference' => str_repeat('r', 121)])->assertSessionHasErrors('reference');
        $this->assertSame('priya@bright.example', $this->lead->fresh()->email);
    }

    public function test_an_erased_lead_that_was_still_waiting_stops_its_clock_and_cannot_be_reopened(): void
    {
        $waiting = $this->makeLead(['first_name' => 'Wanda', 'last_name' => 'Waits', 'email' => 'wanda@wait.example', 'email_normalized' => 'wanda@wait.example', 'phone' => null, 'phone_e164' => null,
            'first_response_at' => null, 'first_response_by' => null, 'sla_status' => 'pending', 'first_response_due_at' => now()->subMinutes(10), 'status' => 'synced']);
        DB::table('follow_ups')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $waiting->id, 'kind' => 'call', 'due_at' => now()->addHour(), 'note' => 'Call Wanda', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        $this->erase('wanda@wait.example')->assertSessionHas('status');

        $w = $waiting->fresh();
        $this->assertTrue($w->isClosed());
        $this->assertSame(Lead::ERASED_REASON, $w->closed_reason);
        $this->assertSame('Personal data erased on request', Lead::closeLabel($w->closed_reason));
        $this->assertSame('cancelled', DB::table('follow_ups')->where('lead_id', $w->id)->value('status'));
        $this->assertNull(DB::table('follow_ups')->where('lead_id', $w->id)->value('note'));

        $before = DB::table('outbox_messages')->count();
        $this->artisan('sla:check')->assertSuccessful();
        $this->assertSame(0, (int) $w->fresh()->escalation_level, 'an erased person is never chased');
        $this->assertSame($before, DB::table('outbox_messages')->count(), 'no alert about the erased lead');

        $this->actingAs($this->admin)->post("/leads/{$w->uuid}/reopen")->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'asked for their data to be erased'));
        $this->assertTrue($w->fresh()->isClosed());
        $page = $this->actingAs($this->admin)->get("/leads/{$w->uuid}/focus")->assertOk();
        $page->assertSee('Personal data erased')->assertDontSee('Reopen this lead')->assertDontSee('Email now')->assertDontSee('should hear back');
    }

    public function test_an_erased_lead_still_opens_and_says_why_it_has_no_details(): void
    {
        $this->fill();
        $this->erase()->assertSessionHas('status');
        $uuid = $this->lead->uuid;
        $this->actingAs($this->admin)->get("/leads/{$uuid}")->assertOk()->assertSee('Personal data erased')->assertSee('Erased person')->assertDontSee('priya@bright.example');
        $this->actingAs($this->admin)->get("/leads/{$uuid}/focus")->assertOk()->assertSee('Personal data erased')->assertDontSee('Priya');
        $this->actingAs($this->admin)->get('/leads/list')->assertOk()->assertDontSee('priya@bright.example');
        $this->actingAs($this->admin)->get('/reports/missed-leads')->assertOk();
    }
}
