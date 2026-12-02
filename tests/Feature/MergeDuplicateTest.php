<?php

namespace Tests\Feature;

use App\Actions\Leads\MergeDuplicate;
use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\CustomField;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Merging a later enquiry from the same person into the earlier lead: nothing is lost, the earlier lead keeps its owner and clock. */
class MergeDuplicateTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private User $viewer;
    private Lead $original;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->viewer = User::factory()->viewer()->create();
        $this->original = $this->lead('Emma', ['message' => 'First enquiry: AC repair', 'phone' => null, 'phone_e164' => null, 'company' => 'Bright Dental', 'owner_id' => $this->owner('Sam Turner')->id,
            'score' => 70, 'tier' => 'hot', 'first_response_at' => now()->subHour(), 'sla_status' => 'met']);
    }

    private function lead(string $first, array $o = []): Lead
    {
        $email = 'emma@bright.example';

        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Anderson', 'email' => $email.Str::random(2), 'email_normalized' => $email.Str::random(2),
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now()->subDay(), 'sla_status' => 'pending']);
    }

    private function dup(array $o = []): Lead
    {
        return $this->lead('Emma', $o + ['status' => Lead::STATUS_DUPLICATE, 'duplicate_of_id' => $this->original->id, 'message' => 'Second enquiry: heating too', 'phone' => '+44 7000 000001', 'phone_e164' => '+447000000001',
            'company' => 'Other name', 'job_title' => 'Owner', 'country' => 'GB', 'received_at' => now()->subHours(3), 'score' => 10]);
    }

    private function fill(Lead $dup): void
    {
        $dup->record('note', 'Called the number, no answer', ['by' => 'Sam']);
        DB::table('messages')->insert(['lead_id' => $dup->id, 'workspace_id' => $this->workspace->id, 'direction' => 'in', 'channel' => 'whatsapp', 'kind' => 'text', 'body' => 'Hello again', 'status' => 'received', 'sender' => 'Emma', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('follow_ups')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $dup->id, 'kind' => 'call', 'due_at' => now()->addDay(), 'note' => 'Call back', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('meetings')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $dup->id, 'title' => 'Visit', 'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(), 'status' => 'scheduled', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('outbox_messages')->insert(['workspace_id' => $this->workspace->id, 'lead_id' => $dup->id, 'channel' => 'email', 'recipient' => 'x@y.example', 'subject' => 'Alert', 'body' => 'b', 'status' => 'sent', 'created_at' => now()]);
    }

    private function merge(Lead $dup, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->member)->post("/leads/{$dup->uuid}/merge");
    }

    public function test_a_merge_moves_everything_fills_blanks_keeps_what_the_earlier_lead_has_and_removes_the_extra_row(): void
    {
        $dup = $this->dup(['custom' => ['1' => 'Gas', '2' => 'Mine']]);
        $this->original->forceFill(['custom' => ['1' => 'Electric']])->save();
        $this->fill($dup);
        $tagVip = Tag::create(['name' => 'VIP', 'slug' => 'vip']);
        $tagHot = Tag::create(['name' => 'Callback', 'slug' => 'callback']);
        $this->original->tags()->attach($tagVip->id);
        $dup->tags()->attach([$tagVip->id, $tagHot->id]);
        $eventsBefore = $this->original->events()->count();
        $dupEvents = $dup->events()->count();

        $this->merge($dup)->assertRedirect("/leads/{$this->original->uuid}/focus")->assertSessionHas('status', fn ($m) => str_starts_with($m, 'Merged.'));

        $this->assertNull(Lead::find($dup->id), 'the extra row is gone');
        $o = $this->original->fresh();
        // what moved
        $this->assertSame(1, DB::table('messages')->where('lead_id', $o->id)->count());
        $this->assertSame(['Call back'], DB::table('follow_ups')->where('lead_id', $o->id)->pluck('note')->all());
        $this->assertSame(1, DB::table('meetings')->where('lead_id', $o->id)->count());
        $this->assertSame(1, DB::table('outbox_messages')->where('lead_id', $o->id)->count());
        $this->assertSame($eventsBefore + $dupEvents + 2, $o->events()->count(), 'its history, plus the note with the second message and the merge line');
        $this->assertEqualsCanonicalizing(['VIP', 'Callback'], $o->tags()->pluck('name')->all());
        // blanks filled, nothing overwritten
        $this->assertSame(['+44 7000 000001', '+447000000001', 'GB', 'Owner'], [$o->phone, $o->phone_e164, $o->country, $o->job_title]);
        $this->assertSame('Bright Dental', $o->company, 'the earlier lead keeps what it has');
        $this->assertSame(['1' => 'Electric', '2' => 'Mine'], $o->custom, 'their value only where the earlier lead had none');
        // identity, owner and clock untouched
        $this->assertSame([70, 'hot', 'met'], [$o->score, $o->tier, $o->sla_status]);
        $this->assertSame($this->original->owner_id, $o->owner_id);
        $this->assertSame('First enquiry: AC repair', $o->message, 'the original message is not replaced');
        // what they wrote the second time is kept
        $note = $o->events()->where('type', 'note')->where('message', 'like', 'Second enquiry, received%')->firstOrFail();
        $this->assertStringContainsString('Second enquiry: heating too', $note->message);
        $merge = $o->events()->where('type', 'merged')->firstOrFail();
        $this->assertStringContainsString('Mona Member merged a duplicate enquiry', $merge->message);
        $log = AuditLog::where('action', 'lead.merged')->firstOrFail();
        $this->assertSame($dup->id, $log->meta['duplicate_id']);
    }

    public function test_only_a_linked_duplicate_of_an_available_normal_lead_can_be_merged_and_a_refusal_changes_nothing(): void
    {
        $plain = $this->lead('Plain');
        $this->merge($plain)->assertSessionHas('error', fn ($m) => str_contains($m, 'not a linked duplicate'));
        $this->assertNotNull(Lead::find($plain->id));

        $dup = $this->dup();
        $this->original->update(['status' => Lead::STATUS_SPAM]);
        $this->merge($dup)->assertSessionHas('error', fn ($m) => str_contains($m, 'duplicate or marked as spam'));
        $this->original->update(['status' => 'synced']);

        $this->original->update(['erased_at' => now()]);
        $this->merge($dup)->assertSessionHas('error', fn ($m) => str_contains($m, 'erased'));
        $this->original->update(['erased_at' => null]);

        $selfDup = $this->dup();
        $selfDup->update(['duplicate_of_id' => $selfDup->id]);
        $this->merge($selfDup)->assertSessionHas('error');

        $this->assertSame(2, Lead::where('status', Lead::STATUS_DUPLICATE)->count());
        $this->assertSame(0, AuditLog::where('action', 'lead.merged')->count());
        $this->merge($dup)->assertSessionHasNoErrors();   // fine once the earlier lead is normal again
        $this->merge($dup)->assertNotFound();   // already merged: the row is gone
    }

    public function test_a_failure_in_the_middle_leaves_both_leads_untouched(): void
    {
        $dup = $this->dup();
        $this->fill($dup);
        DB::table('lead_events')->where('lead_id', $dup->id)->count();
        $before = [$this->original->events()->count(), DB::table('messages')->where('lead_id', $dup->id)->count()];

        // Make the very last step fail: the delete of the duplicate row.
        Lead::deleting(function (Lead $l) use ($dup) {
            if ($l->id === $dup->id) {
                throw new \RuntimeException('disk full');
            }
        });
        try {
            app(MergeDuplicate::class)->handle($dup->fresh(), $this->member);
            $this->fail('expected the failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('disk full', $e->getMessage());
        }
        $this->assertNotNull(Lead::find($dup->id));
        $this->assertSame($before, [$this->original->events()->count(), DB::table('messages')->where('lead_id', $dup->id)->count()], 'everything moved is moved back');
        $this->assertNull($this->original->fresh()->phone, 'nothing was filled in');
        $this->assertSame(0, AuditLog::where('action', 'lead.merged')->count());
    }

    public function test_merge_all_merges_every_duplicate_and_says_how_many(): void
    {
        $a = $this->dup();
        $b = $this->dup(['phone' => null, 'phone_e164' => null, 'message' => 'Third time']);
        $this->actingAs($this->member)->post("/leads/{$this->original->uuid}/merge-duplicates")->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'Merged 2 duplicate enquiries'));
        $this->assertSame(0, Lead::where('duplicate_of_id', $this->original->id)->count());
        $this->assertSame(2, $this->original->events()->where('type', 'merged')->count());
        $this->actingAs($this->member)->post("/leads/{$this->original->uuid}/merge-duplicates")->assertSessionHas('error', fn ($m) => str_contains($m, 'no linked duplicates'));
    }

    public function test_viewers_cannot_merge_and_a_limited_member_cannot_merge_into_a_lead_they_cannot_read(): void
    {
        $dup = $this->dup();
        $this->merge($dup, $this->viewer)->assertForbidden();
        $this->actingAs($this->viewer)->post("/leads/{$this->original->uuid}/merge-duplicates")->assertForbidden();
        $this->assertNotNull(Lead::find($dup->id));

        // The member sees only their own leads: they own the duplicate but not the earlier lead.
        $mine = \App\Models\Owner::create(['name' => 'Mona Member', 'email' => 'mona@x.example', 'capacity_per_day' => 20, 'active' => true, 'user_id' => $this->member->id, 'crm_owner_id' => 'own_mon']);
        $dup->update(['owner_id' => $mine->id]);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();
        $this->merge($dup)->assertSessionHas('error', fn ($m) => str_contains($m, 'not available to you'));
        $this->assertNotNull(Lead::find($dup->id));
    }

    public function test_the_lead_pages_offer_the_merge_to_the_right_people(): void
    {
        $dup = $this->dup();
        $page = $this->actingAs($this->member)->get("/leads/{$dup->uuid}/focus")->assertOk();
        $page->assertSee('Same person as an earlier lead')->assertSee('Open the earlier lead')->assertSee('Merge into the earlier lead');
        $page = $this->actingAs($this->member)->get("/leads/{$this->original->uuid}/focus")->assertOk();
        $page->assertSee('1 later enquiry from the same person')->assertSee('Second enquiry: heating too')->assertSee('Merge into this lead');
        $this->actingAs($this->viewer)->get("/leads/{$this->original->uuid}/focus")->assertOk()->assertSee('1 later enquiry')->assertDontSee('Merge into this lead');
        $this->actingAs($this->viewer)->get("/leads/{$dup->uuid}/focus")->assertOk()->assertDontSee('Merge into the earlier lead');
        $this->actingAs($this->member)->get('/leads/'.$this->lead('Plain')->uuid.'/focus')->assertOk()->assertDontSee('same person');
    }

    public function test_other_workspaces_are_untouched(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $theirs = $this->inWorkspace($other, fn () => Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('o5')->id, 'first_name' => 'Theirs', 'received_at' => now(), 'status' => Lead::STATUS_DUPLICATE, 'duplicate_of_id' => $this->original->id]));
        $this->merge($theirs)->assertNotFound();
        $this->inWorkspace($other, fn () => $this->assertNotNull(Lead::find($theirs->id)));
    }
}
