<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ContactBlock;
use App\Models\Lead;
use App\Models\User;
use App\Services\Leads\LeadPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The do-not-contact list: a person who asked to be left alone is never messaged, and a new enquiry from them is held. */
class DoNotContactTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private User $viewer;
    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->viewer = User::factory()->viewer()->create();
        $this->lead = $this->lead('Priya', 'priya@bright.example', '+447000000001');
    }

    private function lead(string $first, string $email, ?string $phone = null, array $o = []): Lead
    {
        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Nair', 'email' => $email, 'email_normalized' => $email,
            'phone' => $phone, 'phone_e164' => $phone, 'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
    }

    private function followUp(Lead $l): void
    {
        DB::table('follow_ups')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $l->id, 'kind' => 'call', 'due_at' => now()->addDay(), 'note' => 'Call back', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_putting_a_person_on_the_list_blocks_every_lead_of_theirs_and_everything_that_sends(): void
    {
        $again = $this->lead('Priya', 'priya@bright.example', null);   // a second enquiry, same email
        $other = $this->lead('Omar', 'omar@other.example', '+447000000002');
        $this->followUp($this->lead);

        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/do-not-contact", ['reason' => 'Asked by phone'])->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, '2 of their leads'));

        $this->assertSame([false, false, true], [$this->lead->fresh()->consent, $again->fresh()->consent, $other->fresh()->consent]);
        $this->assertEqualsCanonicalizing([['email', 'priya@bright.example'], ['phone', '+447000000001']], ContactBlock::get()->map(fn ($b) => [$b->kind, $b->value])->all());
        $this->assertSame('cancelled', DB::table('follow_ups')->where('lead_id', $this->lead->id)->value('status'));
        $this->assertTrue($this->lead->events()->where('type', 'do_not_contact')->where('message', 'like', '%Mona Member put this person on the do-not-contact list: Asked by phone%')->exists());
        $this->assertSame(1, AuditLog::where('action', 'lead.do_not_contact')->count());

        // nothing can be sent to them
        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/email", ['subject' => 'Hello', 'body' => 'Hi there'])->assertSessionHas('error');
        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/message", ['body' => 'Hi there'])->assertSessionHas('error', fn ($m) => str_contains($m, 'cannot be messaged'));
        $this->assertSame(0, DB::table('messages')->where('lead_id', $this->lead->id)->count());

        $page = $this->actingAs($this->member)->get("/leads/{$this->lead->uuid}/focus")->assertOk();
        $page->assertSee('Allow contact again')->assertSee('Nothing can be sent to them from HizFlow')->assertDontSee('Put on the do-not-contact list');
    }

    public function test_a_new_enquiry_from_a_listed_address_or_number_is_kept_but_held(): void
    {
        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/do-not-contact");
        $owner = $this->owner('Sam Ortega');

        $byEmail = app(LeadPipeline::class)->ingest($this->source(), ['first_name' => 'Priya', 'last_name' => 'Nair', 'email' => 'Priya@Bright.example', 'message' => 'Hello again']);
        $byPhone = app(LeadPipeline::class)->ingest($this->source(), ['first_name' => 'Pri', 'email' => 'new-address@x.example', 'phone' => '+44 7000 000001', 'country' => 'GB', 'message' => 'Hi']);
        $fresh = app(LeadPipeline::class)->ingest($this->source(), ['first_name' => 'Zed', 'email' => 'zed@x.example', 'message' => 'Hello']);

        foreach ([$byEmail, $byPhone] as $l) {
            $l = $l->fresh();
            $this->assertSame([Lead::STATUS_HELD, false, null], [$l->status, $l->consent, $l->owner_id], 'stored, not routed');
            $this->assertTrue($l->events()->where('type', 'held')->where('message', 'like', '%do-not-contact list%')->exists());
        }
        $this->assertNotSame(Lead::STATUS_HELD, $fresh->fresh()->status, 'someone not on the list is handled as usual');
    }

    public function test_allow_contact_again_takes_them_off_and_never_marks_them_as_having_agreed(): void
    {
        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/do-not-contact");
        $this->actingAs($this->viewer)->post("/leads/{$this->lead->uuid}/allow-contact")->assertForbidden();
        $this->assertSame(2, ContactBlock::count());

        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/allow-contact")->assertRedirect()->assertSessionHas('status');
        $this->assertSame(0, ContactBlock::count());
        $this->assertNull($this->lead->fresh()->consent, 'unknown, not agreed');
        $this->assertTrue($this->lead->events()->where('type', 'contact_allowed')->exists());
        $this->actingAs($this->member)->get("/leads/{$this->lead->uuid}/focus")->assertOk()->assertSee('Do not contact this person');

        $fresh = app(LeadPipeline::class)->ingest($this->source(), ['first_name' => 'Priya', 'email' => 'priya@bright.example', 'message' => 'Hello again']);
        $this->assertNotSame(Lead::STATUS_HELD, $fresh->fresh()->status);
    }

    public function test_refused_for_a_viewer_an_erased_lead_and_a_lead_with_nothing_to_block(): void
    {
        $this->actingAs($this->viewer)->post("/leads/{$this->lead->uuid}/do-not-contact")->assertForbidden();
        $none = $this->lead('Nobody', 'x@y.example');
        $none->update(['email_normalized' => null, 'phone_e164' => null]);
        $this->actingAs($this->member)->post("/leads/{$none->uuid}/do-not-contact")->assertSessionHas('error', fn ($m) => str_contains($m, 'no email address or phone'));
        $this->lead->update(['erased_at' => now()]);
        $this->actingAs($this->member)->post("/leads/{$this->lead->uuid}/do-not-contact")->assertSessionHas('error', fn ($m) => str_contains($m, 'erased'));
        $this->assertSame(0, ContactBlock::count());
        $this->actingAs($this->viewer)->get("/leads/{$this->lead->uuid}/focus")->assertOk()->assertDontSee('Do not contact this person');
    }

    public function test_the_settings_list_adds_an_email_or_a_phone_marks_existing_leads_and_removes(): void
    {
        $this->actingAs($this->member)->get('/settings/do-not-contact')->assertOk()->assertSee('Nobody is on the list');

        $this->actingAs($this->member)->post('/settings/do-not-contact', ['value' => ' PRIYA@Bright.example ', 'reason' => 'Asked by letter'])->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, '1 existing lead was marked'));
        $this->assertFalse($this->lead->fresh()->consent);
        $this->actingAs($this->member)->post('/settings/do-not-contact', ['value' => '+44 7700 900123', 'country' => 'GB'])->assertRedirect();
        $this->actingAs($this->member)->post('/settings/do-not-contact', ['value' => 'priya@bright.example'])->assertSessionHas('status', fn ($m) => str_contains($m, 'already on the list'));
        $this->assertSame(2, ContactBlock::count());

        foreach (['', 'not an email or number', 'a@@b', str_repeat('9', 40)] as $bad) {
            $r = $this->actingAs($this->member)->post('/settings/do-not-contact', ['value' => $bad])->assertRedirect();
            $this->assertTrue(session()->has('error') || session()->has('errors'), 'a bad value is refused: '.$bad);
        }
        $this->actingAs($this->member)->post('/settings/do-not-contact', ['value' => ['x']])->assertSessionHasErrors('value');
        $this->assertSame(2, ContactBlock::count());

        $this->actingAs($this->member)->get('/settings/do-not-contact')->assertOk()->assertSee('priya@bright.example')->assertSee('Asked by letter');
        $this->actingAs($this->member)->delete('/settings/do-not-contact/'.ContactBlock::first()->id)->assertRedirect()->assertSessionHas('status');
        $this->assertSame(1, ContactBlock::count());
        $this->assertFalse($this->lead->fresh()->consent, 'a lead already marked stays marked until someone allows it');

        $this->actingAs($this->viewer)->get('/settings/do-not-contact')->assertForbidden();
        $this->actingAs($this->viewer)->post('/settings/do-not-contact', ['value' => 'a@b.example'])->assertForbidden();
    }
}
