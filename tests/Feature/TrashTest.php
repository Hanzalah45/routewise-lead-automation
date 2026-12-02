<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\DealAmountChange;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\TrashItem;
use App\Models\User;
use App\Services\Crm\Native\PipelineProvisioner;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The 30-day trash: a deleted contact, company or deal can be brought back exactly as it was, and the trash never leaks or lies. */
class TrashTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $manager;
    private User $ana;
    private User $ben;
    private Owner $ownerAna;
    private Owner $ownerBen;
    private $pipeline;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $this->manager = User::factory()->manager()->create(['name' => 'Mia Manager']);
        $this->ana = User::factory()->agent()->create(['name' => 'Ana Agent']);
        $this->ben = User::factory()->agent()->create(['name' => 'Ben Agent']);
        $this->ownerAna = $this->owner('Ana Agent');
        $this->ownerBen = $this->owner('Ben Agent');
        $this->ownerAna->update(['user_id' => $this->ana->id]);
        $this->ownerBen->update(['user_id' => $this->ben->id]);
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        app(RecordVisibility::class)->flush();
    }

    private function company(string $name = 'Brightco', ?Owner $owner = null, array $extra = []): Company
    {
        return Company::create($extra + ['name' => $name, 'domain' => strtolower($name).'.example', 'owner_id' => ($owner ?? $this->ownerAna)->id]);
    }

    private function contact(string $first = 'Emma', ?Company $company = null, ?Owner $owner = null, array $extra = []): Contact
    {
        return Contact::create($extra + ['first_name' => $first, 'last_name' => 'Anderson', 'email' => strtolower($first).'@brightco.example', 'company_id' => $company?->id, 'owner_id' => ($owner ?? $this->ownerAna)->id]);
    }

    private function deal(string $name = 'Big deal', ?Contact $contact = null, ?Company $company = null, ?Owner $owner = null): Deal
    {
        $stages = $this->pipeline->stages()->orderBy('position')->get();
        $stage = $stages->firstWhere('name', 'Proposal') ?? $stages->first();

        return Deal::create(['pipeline_id' => $this->pipeline->id, 'stage_id' => $stage->id, 'name' => $name, 'owner_id' => ($owner ?? $this->ownerAna)->id, 'contact_id' => $contact?->id,
            'company_id' => $company?->id, 'amount_cents' => 250000, 'amount_status' => 'estimated', 'currency' => 'USD', 'status' => 'open']);
    }

    private function del(string $kind, $record, ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->manager)->delete("/{$kind}/{$record->uuid}");
    }

    private function restore(TrashItem|int $item, ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->manager)->post('/trash/'.($item instanceof TrashItem ? $item->id : $item).'/restore');
    }

    // ---- contacts

    public function test_a_deleted_contact_comes_back_with_its_notes_deals_and_links(): void
    {
        $co = $this->company();
        $c = $this->contact('Emma', $co, null, ['properties' => ['vip' => true, 'note' => 'Prefers email']]);
        $d = $this->deal('Emma deal', $c, $co);
        Activity::create(['contact_id' => $c->id, 'kind' => 'note', 'body' => 'Called, left a message']);
        $onDeal = Activity::create(['contact_id' => $c->id, 'deal_id' => $d->id, 'kind' => 'note', 'body' => 'Sent the quote']);
        $id = $c->id;
        $uuid = $c->uuid;

        $this->del('contacts', $c)->assertRedirect('/contacts')->assertSessionHas('undo_item')->assertSessionHas('status', fn ($m) => str_contains($m, '30 days'));
        $this->assertNull(Contact::find($id), 'deleted for every list and report');
        $this->assertNull($d->fresh()->contact_id, 'its deal lost the link, as before');
        $this->assertNull($onDeal->fresh()->contact_id);
        $item = TrashItem::firstOrFail();
        $this->assertSame(['contact', 'Emma Anderson', 'emma@brightco.example'], [$item->kind, $item->title, $item->detail]);
        $this->assertSame('Mia Manager', $item->deleted_by);
        $this->assertTrue($item->expires_at->isSameDay(now()->addDays(30)));

        $this->restore($item)->assertRedirect('/contacts')->assertSessionHas('status', fn ($m) => str_contains($m, 'Emma Anderson'));
        $back = Contact::findOrFail($id);
        $this->assertSame($uuid, $back->uuid);
        $this->assertSame(['vip' => true, 'note' => 'Prefers email'], $back->properties);
        $this->assertSame($co->id, $back->company_id);
        $this->assertSame($id, $d->fresh()->contact_id, 'the deal is linked again');
        $this->assertSame($id, $onDeal->fresh()->contact_id);
        $this->assertSame(['Called, left a message', 'Sent the quote'], Activity::where('contact_id', $id)->orderBy('id')->pluck('body')->all());
        $this->assertSame(0, TrashItem::count());
        $this->assertTrue(AuditLog::where('action', 'trash.restored')->exists());
    }

    public function test_a_contact_cannot_come_back_when_its_email_was_taken_and_nothing_changes(): void
    {
        $c = $this->contact('Emma');
        $this->del('contacts', $c);
        Contact::create(['first_name' => 'Pia', 'last_name' => 'Other', 'email' => 'emma@brightco.example', 'owner_id' => $this->ownerAna->id]);

        $this->restore(TrashItem::firstOrFail())->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'emma@brightco.example'));
        $this->assertSame(1, TrashItem::count(), 'still in the trash');
        $this->assertSame(1, Contact::where('email', 'emma@brightco.example')->count());
    }

    public function test_the_same_email_in_another_workspace_does_not_block_a_restore(): void
    {
        $c = $this->contact('Emma');
        $this->del('contacts', $c);
        $other = $this->makeWorkspace('Other customer');
        $this->inWorkspace($other, fn () => Contact::create(['first_name' => 'Same', 'last_name' => 'Mail', 'email' => 'emma@brightco.example']));

        $this->restore(TrashItem::firstOrFail())->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(1, Contact::where('email', 'emma@brightco.example')->count());
    }

    public function test_a_contacts_company_or_owner_that_has_gone_since_is_dropped_not_invented(): void
    {
        $co = $this->company('Goneco');
        $c = $this->contact('Emma', $co);
        $this->del('contacts', $c);
        DB::table('companies')->where('id', $co->id)->delete();
        DB::table('owners')->where('id', $this->ownerAna->id)->delete();

        $this->restore(TrashItem::firstOrFail())->assertSessionMissing('error');
        $back = Contact::where('email', 'emma@brightco.example')->firstOrFail();
        $this->assertNull($back->company_id);
        $this->assertNull($back->owner_id);
    }

    // ---- companies

    public function test_a_deleted_company_comes_back_and_its_people_and_deals_are_linked_again(): void
    {
        $co = $this->company();
        $c = $this->contact('Emma', $co);
        $d = $this->deal('Co deal', null, $co);
        $this->del('companies', $co)->assertRedirect('/companies')->assertSessionHas('undo_item');
        $this->assertNull($c->fresh()->company_id);
        $this->assertNull($d->fresh()->company_id);

        $this->restore(TrashItem::firstOrFail())->assertRedirect('/companies');
        $this->assertSame($co->id, $c->fresh()->company_id);
        $this->assertSame($co->id, $d->fresh()->company_id);
        $this->assertSame('Brightco', Company::findOrFail($co->id)->name);
    }

    public function test_a_company_whose_domain_was_taken_cannot_come_back(): void
    {
        $co = $this->company();
        $this->del('companies', $co);
        $this->company('Brightco2', null, ['domain' => 'brightco.example']);
        $this->restore(TrashItem::firstOrFail())->assertSessionHas('error', fn ($m) => str_contains($m, 'brightco.example'));
        $this->assertSame(1, TrashItem::count());
    }

    // ---- deals

    public function test_a_deleted_deal_comes_back_with_its_notes_and_amount_history(): void
    {
        $c = $this->contact();
        $d = $this->deal('Big deal', $c);
        Activity::create(['deal_id' => $d->id, 'contact_id' => $c->id, 'kind' => 'task', 'body' => 'Send contract']);
        DealAmountChange::create(['deal_id' => $d->id, 'old_amount_cents' => 100000, 'new_amount_cents' => 250000, 'source' => 'manual']);
        $this->del('deals', $d)->assertRedirect('/deals')->assertSessionHas('undo_item');
        $this->assertSame(0, Activity::where('deal_id', $d->id)->count());
        $this->assertSame(0, DealAmountChange::where('deal_id', $d->id)->count());

        $this->restore(TrashItem::firstOrFail())->assertRedirect('/deals');
        $back = Deal::findOrFail($d->id);
        $this->assertSame(['Big deal', 250000, $c->id], [$back->name, (int) $back->amount_cents, $back->contact_id]);
        $this->assertSame('Send contract', Activity::where('deal_id', $d->id)->value('body'));
        $this->assertSame(1, DealAmountChange::where('deal_id', $d->id)->count());
    }

    public function test_a_deal_whose_stage_was_removed_comes_back_in_the_first_stage_and_a_missing_pipeline_blocks_it(): void
    {
        $d = $this->deal('Stage gone');
        $stageId = $d->stage_id;
        $this->del('deals', $d);
        DB::table('pipeline_stages')->where('id', $stageId)->delete();
        $this->restore(TrashItem::firstOrFail())->assertSessionMissing('error');
        $first = $this->pipeline->stages()->orderBy('position')->first();
        $this->assertSame($first->id, Deal::findOrFail($d->id)->stage_id);

        $d2 = $this->deal('Pipeline gone');
        $this->del('deals', $d2);
        $item = TrashItem::firstOrFail();
        $payload = $item->data();
        $payload['row']['pipeline_id'] = 999999;
        $item->update(['payload' => json_encode($payload)]);
        $this->restore($item)->assertSessionHas('error', fn ($m) => str_contains($m, 'pipeline'));
        $this->assertNull(Deal::find($d2->id));
        $this->assertSame(1, TrashItem::count());
    }

    public function test_a_deals_contact_deleted_since_is_left_empty(): void
    {
        $c = $this->contact();
        $d = $this->deal('Linked', $c);
        $this->del('deals', $d);
        DB::table('contacts')->where('id', $c->id)->delete();
        $this->restore(TrashItem::firstOrFail())->assertSessionMissing('error');
        $this->assertNull(Deal::findOrFail($d->id)->contact_id);
    }

    // ---- who may see and restore

    public function test_a_member_sees_and_restores_only_what_they_could_have_deleted(): void
    {
        $mine = $this->contact('Mine', null, $this->ownerAna);
        $his = $this->contact('Owen', null, $this->ownerBen);
        $this->del('contacts', $mine);
        $this->del('contacts', $his);
        $mineItem = TrashItem::where('title', 'Mine Anderson')->firstOrFail();
        $hisItem = TrashItem::where('title', 'Owen Anderson')->firstOrFail();

        $this->actingAs($this->ana)->get('/settings/trash')->assertOk()->assertSee('Mine Anderson')->assertDontSee('Owen Anderson');
        $this->restore($hisItem, $this->ana)->assertForbidden();
        $this->actingAs($this->ana)->delete('/trash/'.$hisItem->id)->assertForbidden();
        $this->assertSame(2, TrashItem::count());
        $this->restore($mineItem, $this->ana)->assertRedirect('/contacts');
        $this->assertNotNull(Contact::where('first_name', 'Mine')->first());

        $this->actingAs($this->manager)->get('/settings/trash')->assertOk()->assertSee('Owen Anderson');
    }

    public function test_a_viewer_cannot_open_or_use_the_trash_and_other_workspaces_are_invisible(): void
    {
        $c = $this->contact();
        $this->del('contacts', $c);
        $item = TrashItem::firstOrFail();
        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->get('/settings/trash')->assertForbidden();
        $this->restore($item, $viewer)->assertForbidden();

        $other = $this->makeWorkspace('Other customer');
        $theirs = $this->inWorkspace($other, fn () => TrashItem::create(['kind' => 'contact', 'record_id' => 1, 'title' => 'Secret Person', 'payload' => '{}', 'deleted_at' => now(), 'expires_at' => now()->addDays(30)]));
        $this->actingAs($this->manager)->get('/settings/trash')->assertOk()->assertDontSee('Secret Person');
        $this->restore($theirs)->assertNotFound();
        $this->actingAs($this->manager)->delete('/trash/'.$theirs->id)->assertNotFound();
    }

    public function test_a_member_who_may_not_delete_a_record_leaves_nothing_in_the_trash(): void
    {
        $his = $this->contact('Owen', null, $this->ownerBen);
        $this->actingAs($this->ana)->delete('/contacts/'.$his->uuid)->assertStatus(404);   // not even visible to her
        $this->assertSame(0, TrashItem::count());
        $this->assertNotNull(Contact::find($his->id));
    }

    // ---- the trash itself

    public function test_removing_for_good_and_restoring_twice_behave(): void
    {
        $a = $this->contact('Aaa');
        $b = $this->contact('Bbb');
        $this->del('contacts', $a);
        $this->del('contacts', $b);
        $itemA = TrashItem::where('record_id', $a->id)->firstOrFail();
        $itemB = TrashItem::where('record_id', $b->id)->firstOrFail();

        $this->actingAs($this->manager)->delete('/trash/'.$itemA->id)->assertRedirect('/settings/trash')->assertSessionHas('status', 'Removed for good.');
        $this->assertNull(Contact::find($a->id));
        $this->assertSame(1, TrashItem::count());
        $this->assertTrue(AuditLog::where('action', 'trash.purged')->exists());

        $this->restore($itemB)->assertSessionMissing('error');
        $this->restore($itemB)->assertNotFound();   // already out of the trash
        $this->assertSame(1, Contact::where('id', $b->id)->count());
    }

    public function test_a_record_that_exists_again_is_not_restored_over(): void
    {
        $c = $this->contact();
        $this->del('contacts', $c);
        $item = TrashItem::firstOrFail();
        DB::table('contacts')->insert(['id' => $c->id, 'workspace_id' => $this->workspace->id, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'first_name' => 'Squatter', 'created_at' => now(), 'updated_at' => now()]);
        $this->restore($item)->assertSessionHas('error', fn ($m) => str_contains($m, 'already exists'));
        $this->assertSame('Squatter', Contact::find($c->id)->first_name);
    }

    public function test_a_damaged_item_says_so_instead_of_crashing(): void
    {
        $c = $this->contact();
        $this->del('contacts', $c);
        $item = TrashItem::firstOrFail();
        $item->update(['payload' => 'not json at all']);
        $this->restore($item)->assertSessionHas('error', fn ($m) => str_contains($m, 'damaged'));
        $this->assertSame(1, TrashItem::count());
    }

    public function test_items_older_than_thirty_days_are_hidden_and_removed_by_the_nightly_prune(): void
    {
        $old = $this->contact('Old');
        $new = $this->contact('Fresh');
        $this->del('contacts', $old);
        $this->del('contacts', $new);
        TrashItem::where('record_id', $old->id)->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($this->manager)->get('/settings/trash')->assertOk()->assertSee('Fresh Anderson')->assertDontSee('Old Anderson');
        $this->artisan('routewise:prune')->assertSuccessful();
        $this->assertSame(1, TrashItem::count());
        $this->assertSame('Fresh Anderson', TrashItem::firstOrFail()->title);
    }

    public function test_the_trash_page_and_the_undo_button_show_up(): void
    {
        $this->actingAs($this->manager)->get('/settings/trash')->assertOk()->assertSee('The trash is empty');
        $c = $this->contact('Zoë Müller');
        $this->actingAs($this->manager)->followingRedirects()->delete("/contacts/{$c->uuid}")->assertOk()->assertSee('Undo')->assertSee('30 days');
        $this->actingAs($this->manager)->get('/settings/trash')->assertOk()->assertSee('Zoë Müller')->assertSee('Bring back')->assertSee('Removed for good in 30 days');
        $this->actingAs($this->manager)->get('/settings')->assertOk()->assertSee('Trash');
    }

    public function test_a_long_trash_list_is_paged_not_cut(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            TrashItem::create(['kind' => 'contact', 'record_id' => 5000 + $i, 'title' => "Person {$i}", 'payload' => '{}', 'deleted_at' => now()->subMinutes($i), 'expires_at' => now()->addDays(30)]);
        }
        $page = $this->actingAs($this->manager)->get('/settings/trash')->assertOk();
        $page->assertSee('In the trash · 60')->assertSeeText('Showing')->assertSeeText('of 60');
        $this->actingAs($this->manager)->get('/settings/trash?page=2')->assertOk();
        $this->actingAs($this->manager)->get('/settings/trash?page=999')->assertOk();
    }
}
