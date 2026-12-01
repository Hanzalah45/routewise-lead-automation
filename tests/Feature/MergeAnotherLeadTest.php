<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadMerge;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Merging two ordinary leads by hand, and undoing a merge (of either kind) within 30 days. */
class MergeAnotherLeadTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;
    private User $viewer;
    private Lead $stays;
    private Lead $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->viewer = User::factory()->viewer()->create();
        $this->stays = $this->lead('Priya', 'priya@bright.example', ['message' => 'AC repair', 'company' => 'Bright Dental', 'owner_id' => $this->owner('Sam Ortega')->id, 'score' => 70, 'tier' => 'hot']);
        $this->other = $this->lead('Priyanka', 'priyanka@other.example', ['message' => 'Heating too', 'phone' => '+44 7000 000001', 'phone_e164' => '+447000000001',
            'company' => 'Other name', 'job_title' => 'Owner', 'country' => 'GB', 'custom' => ['2' => 'Mine'], 'owner_id' => $this->owner('Ana Agent')->id, 'received_at' => now()->subHours(5)]);
    }

    private function lead(string $first, string $email, array $o = []): Lead
    {
        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Nair', 'email' => $email, 'email_normalized' => $email,
            'consent' => true, 'score' => 40, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now()->subDay(), 'sla_status' => 'pending']);
    }

    private function fill(Lead $l): void
    {
        $l->record('note', 'Called, no answer', ['by' => 'Sam']);
        DB::table('messages')->insert(['lead_id' => $l->id, 'workspace_id' => $this->workspace->id, 'direction' => 'in', 'channel' => 'whatsapp', 'kind' => 'text', 'body' => 'Hello again', 'status' => 'received', 'sender' => 'Priya', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('follow_ups')->insert(['workspace_id' => $this->workspace->id, 'uuid' => (string) Str::uuid(), 'lead_id' => $l->id, 'kind' => 'call', 'due_at' => now()->addDay(), 'note' => 'Call back', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('crm_sync_attempts')->insert(['lead_id' => $l->id, 'attempt' => 1, 'outcome' => 'retry', 'error' => 'timeout', 'created_at' => now()]);
        DB::table('webhook_deliveries')->insert(['source_slug' => 'form', 'outcome' => 'accepted', 'http_status' => 202, 'lead_id' => $l->id, 'created_at' => now(), 'workspace_id' => $this->workspace->id]);
    }

    private function mergeOther(?User $as = null, ?Lead $into = null, ?Lead $pick = null)
    {
        return $this->actingAs($as ?? $this->member)->post('/leads/'.($into ?? $this->stays)->uuid.'/merge-another', ['other' => ($pick ?? $this->other)->uuid]);
    }

    private function undo(LeadMerge $m, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->member)->post($this->undoUrlFor(Lead::findOrFail($m->survivor_id), $m));
    }

    private function undoUrlFor(Lead $survivor, LeadMerge $m): string
    {
        return "/leads/{$survivor->uuid}/merges/{$m->id}/undo";
    }

    public function test_two_ordinary_leads_merge_into_the_one_you_are_on(): void
    {
        $this->fill($this->other);
        $tagA = Tag::create(['name' => 'VIP', 'slug' => 'vip']);
        $tagB = Tag::create(['name' => 'Callback', 'slug' => 'callback']);
        $this->stays->tags()->attach($tagA->id);
        $this->other->tags()->attach([$tagA->id, $tagB->id]);
        $events = $this->stays->events()->count() + $this->other->events()->count();

        $this->mergeOther()->assertRedirect("/leads/{$this->stays->uuid}/focus")->assertSessionHas('status', fn ($m) => str_contains($m, 'Priyanka Nair') && str_contains($m, 'undo'));

        $this->assertNull(Lead::find($this->other->id), 'the other lead is gone');
        $s = $this->stays->fresh();
        $this->assertSame(1, DB::table('messages')->where('lead_id', $s->id)->count());
        $this->assertSame(['Call back'], DB::table('follow_ups')->where('lead_id', $s->id)->pluck('note')->all());
        $this->assertEqualsCanonicalizing(['VIP', 'Callback'], $s->tags()->pluck('name')->all());
        $this->assertSame($events + 2, $s->events()->count(), 'both histories, plus the note with what they wrote and the merge line');
        $this->assertSame(['+44 7000 000001', 'GB', 'Owner', 'Bright Dental'], [$s->phone, $s->country, $s->job_title, $s->company], 'blanks filled, nothing overwritten');
        $this->assertSame([70, 'hot', $this->stays->owner_id], [$s->score, $s->tier, $s->owner_id], 'score, tier and owner stay');
        $this->assertSame('AC repair', $s->message);
        $this->assertTrue($s->events()->where('type', 'note')->where('message', 'like', 'From the merged lead Priyanka Nair%Heating too')->exists());
        $this->assertTrue($s->events()->where('type', 'merged')->where('message', 'like', 'Mona Member merged the lead Priyanka Nair%')->exists());
        $m = LeadMerge::firstOrFail();
        $this->assertSame(['manual', $s->id, $this->other->id, 'Mona Member'], [$m->how, $m->survivor_id, $m->merged_lead_id, $m->merged_by]);
        $this->assertSame($this->other->id, AuditLog::where('action', 'lead.merged')->firstOrFail()->meta['merged_lead_id']);
    }

    public function test_bad_picks_are_refused_and_change_nothing(): void
    {
        $this->actingAs($this->member)->post("/leads/{$this->stays->uuid}/merge-another", [])->assertSessionHas('error', fn ($m) => str_contains($m, 'Pick the lead'));
        $this->actingAs($this->member)->post("/leads/{$this->stays->uuid}/merge-another", ['other' => 'not-a-lead'])->assertSessionHas('error', fn ($m) => str_contains($m, 'Pick the lead'));
        $this->actingAs($this->member)->post("/leads/{$this->stays->uuid}/merge-another", ['other' => ['x']])->assertSessionHas('error');
        $this->mergeOther(null, $this->stays, $this->stays)->assertSessionHas('error', fn ($m) => str_contains($m, 'itself'));

        $this->stays->update(['status' => Lead::STATUS_SPAM]);
        $this->mergeOther()->assertSessionHas('error', fn ($m) => str_contains($m, 'duplicate or marked as spam'));
        $this->stays->update(['status' => 'synced', 'erased_at' => now()]);
        $this->mergeOther()->assertSessionHas('error', fn ($m) => str_contains($m, 'erased'));
        $this->stays->update(['erased_at' => null]);

        $this->assertNotNull(Lead::find($this->other->id));
        $this->assertSame(0, LeadMerge::count());
        $this->assertSame(0, AuditLog::where('action', 'lead.merged')->count());
    }

    public function test_a_viewer_cannot_merge_or_undo_and_another_workspace_cannot_be_reached(): void
    {
        $this->mergeOther($this->viewer)->assertForbidden();
        $this->assertNotNull(Lead::find($this->other->id));

        $ws = $this->makeWorkspace('Other customer');
        $foreign = $this->inWorkspace($ws, fn () => Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('foreign')->id, 'first_name' => 'Zed', 'email' => 'zed@elsewhere.example',
            'email_normalized' => 'zed@elsewhere.example', 'consent' => true, 'score' => 10, 'tier' => 'cold', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']));
        $this->actingAs($this->member)->post("/leads/{$this->stays->uuid}/merge-another", ['other' => $foreign->uuid])->assertSessionHas('error', fn ($m) => str_contains($m, 'Pick the lead'));
        $this->assertTrue($this->inWorkspace($ws, fn () => Lead::whereKey($foreign->id)->exists()), 'the other customer\'s lead is untouched');

        $this->mergeOther()->assertRedirect();
        $this->undo(LeadMerge::firstOrFail(), $this->viewer)->assertForbidden();
        $this->assertNull(Lead::find($this->other->id), 'still merged');
    }

    public function test_the_page_offers_the_merge_and_then_the_undo(): void
    {
        $this->actingAs($this->member)->get("/leads/{$this->stays->uuid}/focus")->assertOk()->assertSee('Merge another lead into this one')->assertDontSee('Undo merge');
        $this->mergeOther();
        $this->actingAs($this->member)->get("/leads/{$this->stays->uuid}/focus")->assertOk()->assertSee('Priyanka Nair')->assertSee('Undo merge');
        $this->actingAs($this->viewer)->get("/leads/{$this->stays->uuid}/focus")->assertOk()->assertDontSee('Merge another lead into this one')->assertDontSee('Undo merge');
    }

    public function test_undo_brings_the_other_lead_back_exactly_and_keeps_what_was_done_since(): void
    {
        $this->fill($this->other);
        $tagA = Tag::create(['name' => 'VIP', 'slug' => 'vip']);
        $tagB = Tag::create(['name' => 'Callback', 'slug' => 'callback']);
        $this->stays->tags()->attach($tagA->id);
        $this->other->tags()->attach([$tagA->id, $tagB->id]);
        $dupOfOther = $this->lead('Priyanka', 'priyanka@other.example', ['status' => Lead::STATUS_DUPLICATE, 'duplicate_of_id' => $this->other->id]);
        $before = (array) DB::table('leads')->where('id', $this->other->id)->first();
        $staysBefore = (array) DB::table('leads')->where('id', $this->stays->id)->first();
        $otherEvents = $this->other->events()->pluck('id')->all();
        $staysEvents = $this->stays->events()->pluck('id')->all();

        $this->mergeOther();
        $this->assertSame($this->stays->id, $dupOfOther->fresh()->duplicate_of_id, 'duplicates of the other lead now point at the lead that stayed');
        $this->stays->fresh()->record('note', 'Written after the merge', ['by' => 'Mona']);
        $m = LeadMerge::firstOrFail();

        $this->undo($m)->assertRedirect("/leads/{$this->other->uuid}/focus")->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Undone.'));

        $back = (array) DB::table('leads')->where('id', $this->other->id)->first();
        $this->assertSame($before, $back, 'the same row, the same id, every field as it was');
        $this->assertSame($otherEvents, $this->other->events()->where('type', '!=', 'merge_undone')->orderBy('id')->pluck('id')->all(), 'its own history is home again');
        $this->assertSame(1, DB::table('messages')->where('lead_id', $this->other->id)->count());
        $this->assertSame(0, DB::table('messages')->where('lead_id', $this->stays->id)->count());
        $this->assertSame(['Call back'], DB::table('follow_ups')->where('lead_id', $this->other->id)->pluck('note')->all());
        $this->assertSame(1, DB::table('crm_sync_attempts')->where('lead_id', $this->other->id)->count(), 'the CRM attempt log came back');
        $this->assertSame(1, DB::table('webhook_deliveries')->where('lead_id', $this->other->id)->count(), 'the delivery log is linked again');
        $this->assertEqualsCanonicalizing(['VIP', 'Callback'], $this->other->tags()->pluck('name')->all());
        $this->assertSame(['VIP'], $this->stays->tags()->pluck('name')->all(), 'the tag the merge added is taken off again');
        $this->assertSame($this->other->id, $dupOfOther->fresh()->duplicate_of_id);

        $s = (array) DB::table('leads')->where('id', $this->stays->id)->first();
        unset($s['updated_at'], $staysBefore['updated_at']);
        $this->assertSame($staysBefore, $s, 'the lead that stayed has its own fields back');
        $kept = $this->stays->events()->pluck('type', 'id');
        $this->assertSame(count($staysEvents) + 2, $kept->count(), 'its own history, the note written after the merge and the undo line');
        $this->assertFalse($kept->contains('merged'), 'the merge line is gone');
        $this->assertTrue($this->stays->events()->where('message', 'Written after the merge')->exists());
        $this->assertNotNull($m->fresh()->undone_at);
        $this->assertTrue($this->other->events()->where('type', 'merge_undone')->exists());
        $this->assertSame(1, AuditLog::where('action', 'lead.merge_undone')->count());

        $this->undo($m)->assertSessionHas('error', fn ($e) => str_contains($e, 'already undone'));
    }

    public function test_a_field_somebody_changed_after_the_merge_is_not_reverted(): void
    {
        $this->mergeOther();
        $this->assertSame('GB', $this->stays->fresh()->country);
        $this->stays->fresh()->update(['country' => 'FR']);

        $this->undo(LeadMerge::firstOrFail())->assertRedirect();
        $this->assertSame('FR', $this->stays->fresh()->country, 'a change made after the merge stays');
        $this->assertNull($this->stays->fresh()->job_title, 'what the merge filled and nobody changed goes back');
    }

    public function test_a_merged_duplicate_can_be_undone_too(): void
    {
        $dup = $this->lead('Priya', 'priya@bright.example', ['status' => Lead::STATUS_DUPLICATE, 'duplicate_of_id' => $this->stays->id, 'message' => 'Second enquiry']);
        $this->actingAs($this->member)->post("/leads/{$dup->uuid}/merge")->assertRedirect();
        $m = LeadMerge::firstOrFail();
        $this->assertSame('duplicate', $m->how);
        $this->assertNull(Lead::find($dup->id));

        $this->undo($m)->assertRedirect("/leads/{$dup->uuid}/focus");
        $back = Lead::findOrFail($dup->id);
        $this->assertSame([Lead::STATUS_DUPLICATE, $this->stays->id], [$back->status, $back->duplicate_of_id], 'it is a linked duplicate again');
    }

    public function test_undo_is_refused_after_30_days_when_the_lead_is_erased_or_when_the_number_is_taken(): void
    {
        $this->mergeOther();
        $m = LeadMerge::firstOrFail();

        DB::table('lead_merges')->where('id', $m->id)->update(['created_at' => now()->subDays(31)]);
        $this->undo($m)->assertSessionHas('error', fn ($e) => str_contains($e, '30 days'));
        DB::table('lead_merges')->where('id', $m->id)->update(['created_at' => now()]);

        $this->stays->update(['erased_at' => now()]);
        $this->undo($m)->assertSessionHas('error', fn ($e) => str_contains($e, 'erased'));
        $this->stays->update(['erased_at' => null]);

        $this->assertNull(Lead::find($this->other->id));
        $this->assertNull($m->fresh()->undone_at);
        $this->assertSame(0, AuditLog::where('action', 'lead.merge_undone')->count());
    }

    public function test_a_merge_can_only_be_undone_from_the_lead_that_stayed(): void
    {
        $this->mergeOther();
        $m = LeadMerge::firstOrFail();
        $third = $this->lead('Third', 'third@x.example');
        $this->actingAs($this->member)->post($this->undoUrlFor($third, $m))->assertNotFound();
        $this->assertNull(Lead::find($this->other->id));
    }

    public function test_a_privacy_erase_removes_the_saved_copy_and_old_copies_are_pruned(): void
    {
        $this->mergeOther();
        $this->assertSame(1, LeadMerge::count());
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post('/settings/privacy/erase', ['q' => 'priyanka@other.example', 'confirm' => 'ERASE']);
        $this->assertSame(0, LeadMerge::count(), 'the saved copy of the removed lead holds their data, so it goes too');

        $this->mergeOther(null, $this->lead('Old', 'old@x.example'), $this->lead('Older', 'older@x.example'));
        DB::table('lead_merges')->update(['created_at' => now()->subDays(31)]);
        $this->artisan('routewise:prune')->assertSuccessful();
        $this->assertSame(0, LeadMerge::count());
    }
}
