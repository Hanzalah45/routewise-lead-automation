<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CustomField;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Models\User;
use App\Services\Privacy\PersonData;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Giving several ticked leads to one person at once, and the workspace's own fields on leads. */
class BulkAssignAndFieldsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $manager;
    private User $member;
    private Owner $sam;
    private Owner $dan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
        $this->manager = User::factory()->manager()->create(['name' => 'Mia Manager']);
        $this->member = User::factory()->agent()->create(['name' => 'Mona Member']);
        $this->sam = $this->owner('Sam Turner');
        $this->dan = $this->owner('Dan Cole');
    }

    private function lead(string $first, ?Owner $owner = null, array $o = []): Lead
    {
        $email = Str::slug($first.'-'.Str::random(4)).'@bright.example';

        return Lead::create($o + ['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => 'Anderson', 'email' => $email, 'email_normalized' => $email,
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'owner_id' => $owner?->id, 'sla_status' => 'pending', 'first_response_due_at' => now()->addMinutes(30)]);
    }

    private function give(array $leads, $ownerId, ?User $as = null, array $extra = [])
    {
        return ($this->actingAs($as ?? $this->manager))->post('/leads/bulk-assign', ['ids' => collect($leads)->pluck('uuid')->all(), 'owner_id' => $ownerId] + $extra);
    }

    // ---- bulk hand-over

    public function test_a_manager_gives_ticked_leads_to_one_person_with_history_alerts_and_a_summary(): void
    {
        $a = $this->lead('Alma', $this->sam);
        $b = $this->lead('Boris', $this->sam);
        $c = $this->lead('Cleo');   // nobody's
        $mine = $this->lead('Dana', $this->dan);   // already Dan's
        $closed = $this->lead('Closed', $this->sam, ['closed_at' => now(), 'closed_reason' => 'not_interested']);

        $page = $this->actingAs($this->manager)->get('/leads/bulk-assign?'.http_build_query(['ids' => [$a->uuid, $b->uuid, $c->uuid, $mine->uuid, $closed->uuid]]))->assertOk();
        $page->assertSee('Give 5 leads to someone')->assertSee('Alma Anderson')->assertSee('Now: Sam Turner')->assertSee('Now: Unassigned')->assertSee('1 of these is closed and will be left alone');
        $this->assertSame($this->sam->id, $a->fresh()->owner_id, 'looking at the page changes nothing');

        $r = $this->give([$a, $b, $c, $mine, $closed], $this->dan->id, null, ['reason' => 'Sam is on leave']);
        $r->assertRedirect('/leads/list')->assertSessionHas('status', fn ($m) => str_contains($m, 'Gave 3 leads to Dan Cole') && str_contains($m, '1 already belonged') && str_contains($m, '1 closed lead was left alone'));

        foreach ([$a, $b, $c] as $l) {
            $this->assertSame($this->dan->id, $l->fresh()->owner_id);
            $this->assertTrue($l->events()->where('type', 'reassigned')->where('message', 'like', '%Mia Manager%Sam is on leave%')->exists());
        }
        $this->assertSame($this->sam->id, $closed->fresh()->owner_id, 'a closed lead is left alone');
        $this->assertSame(0, $mine->events()->where('type', 'reassigned')->count());
        $this->assertSame(3, OutboxMessage::where('recipient', $this->dan->email)->where('subject', 'like', 'Lead assigned to you%')->count());
        $log = AuditLog::where('action', 'leads.bulk_reassigned')->firstOrFail();
        $this->assertSame([$this->dan->id, 3, 1, 1], [$log->meta['to_owner_id'], $log->meta['moved'], $log->meta['already_theirs'], $log->meta['closed_skipped']]);
    }

    public function test_nobody_can_be_chosen_and_bad_choices_change_nothing(): void
    {
        $a = $this->lead('Alma', $this->sam);
        $this->give([$a], 'none')->assertSessionHas('status', fn ($m) => str_contains($m, 'nobody (unassigned)'));
        $this->give([$this->lead('Zed', $this->sam)], '')->assertSessionHasErrors('owner_id');   // an empty choice never unassigns
        $this->actingAs($this->manager)->post('/leads/bulk-assign', ['ids' => [$this->lead('Yan', $this->sam)->uuid]])->assertSessionHasErrors('owner_id');
        $this->assertSame(2, Lead::where('owner_id', $this->sam->id)->count());
        $this->assertNull($a->fresh()->owner_id);

        $b = $this->lead('Boris', $this->sam);
        $other = $this->makeWorkspace('Other customer');
        $theirs = $this->inWorkspace($other, fn () => $this->owner('Their Person'));
        $inactive = $this->owner('Retired Rita', null, null, 20, false);
        foreach ([$theirs->id, $inactive->id, 999999, 'abc', [1]] as $bad) {
            $this->give([$b], $bad)->assertSessionHasErrors('owner_id');
        }
        $this->give([$b], $this->dan->id, null, ['reason' => str_repeat('r', 201)])->assertSessionHasErrors('reason');
        $this->assertSame($this->sam->id, $b->fresh()->owner_id);
    }

    public function test_odd_selections_never_crash_and_are_capped(): void
    {
        $a = $this->lead('Alma', $this->sam);
        $this->actingAs($this->manager)->get('/leads/bulk-assign')->assertRedirect('/leads/list')->assertSessionHas('error');
        $this->actingAs($this->manager)->get('/leads/bulk-assign?ids=notanarray')->assertRedirect('/leads/list');
        $this->actingAs($this->manager)->get('/leads/bulk-assign?ids[]=1&ids[]=%3Cb%3E&ids[][]=x')->assertRedirect('/leads/list');
        $this->actingAs($this->manager)->post('/leads/bulk-assign', ['owner_id' => $this->dan->id])->assertRedirect('/leads/list')->assertSessionHas('error');
        $this->actingAs($this->manager)->post('/leads/bulk-assign', ['ids' => [(string) Str::uuid()], 'owner_id' => $this->dan->id])->assertSessionHas('error');
        $this->assertSame($this->sam->id, $a->fresh()->owner_id);

        $leads = collect(range(1, 105))->map(fn ($i) => $this->lead("Bulk{$i}", $this->sam));
        $this->give($leads->all(), $this->dan->id)->assertSessionHas('status', fn ($m) => str_contains($m, 'Gave 100 leads'));
        $this->assertSame(100, Lead::where('owner_id', $this->dan->id)->count());
        $this->actingAs($this->manager)->get('/leads/bulk-assign?'.http_build_query(['ids' => $leads->pluck('uuid')->all()]))->assertOk()->assertSee('You ticked more than 100');
    }

    public function test_who_may_use_it_and_what_they_may_touch(): void
    {
        $a = $this->lead('Alma', $this->sam);
        $viewer = User::factory()->viewer()->create();
        $this->give([$a], $this->dan->id, $viewer)->assertForbidden();
        $this->actingAs($viewer)->get('/leads/bulk-assign?ids[]='.$a->uuid)->assertForbidden();

        // A member may give leads only when the workspace allows it, and only leads they can read.
        $this->owner('Mona Member')->update(['user_id' => $this->member->id]);
        $monasOwner = Owner::where('user_id', $this->member->id)->first();
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        $mine = $this->lead('Mine', $monasOwner);
        $his = $this->lead('His', $this->sam);
        app(RecordVisibility::class)->flush();
        $this->give([$mine, $his], $this->dan->id, $this->member)->assertSessionHas('status', fn ($m) => str_contains($m, 'Gave 1 lead to Dan Cole'));
        $this->assertSame($this->dan->id, $mine->fresh()->owner_id);
        $this->assertSame($this->sam->id, $his->fresh()->owner_id, 'a lead the member cannot read is not touched');

        Setting::put(RecordVisibility::REASSIGN_KEY, '0');
        app(RecordVisibility::class)->flush();
        $this->give([$this->lead('Another', $monasOwner)], $this->dan->id, $this->member)->assertForbidden();
    }

    public function test_other_workspaces_leads_are_never_touched(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $theirs = $this->inWorkspace($other, fn () => Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('o3')->id, 'first_name' => 'Theirs', 'received_at' => now(), 'status' => 'synced']));
        $this->give([$theirs], $this->dan->id)->assertSessionHas('error');
        $this->inWorkspace($other, fn () => $this->assertNull(Lead::firstOrFail()->owner_id));
    }

    public function test_the_list_offers_giving_only_to_people_who_may_and_checkboxes_follow(): void
    {
        $this->lead('Alma', $this->sam);
        $this->actingAs($this->manager)->get('/leads/list')->assertOk()->assertSee('Give selected to someone')->assertSee('name="ids[]"', false);
        $this->actingAs(User::factory()->viewer()->create())->get('/leads/list')->assertOk()->assertDontSee('Give selected to someone');
        $this->assertTrue(route('leads.bulk-assign') !== route('leads.index'));
    }

    // ---- your own fields

    private function addField(string $name, string $kind, string $options = '', ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->post('/settings/fields', ['name' => $name, 'kind' => $kind, 'options' => $options]);
    }

    public function test_admins_define_fields_of_every_kind_with_checked_names_and_options(): void
    {
        $this->addField('Postcode', 'text')->assertRedirect('/settings/fields')->assertSessionHas('status');
        $this->addField('Budget', 'number')->assertSessionHasNoErrors();
        $this->addField('Install date', 'date')->assertSessionHasNoErrors();
        $this->addField('Has pets', 'yes_no')->assertSessionHasNoErrors();
        $this->addField('Service needed', 'choice', "  AC repair \nHeating\n\nHeating\nInstall")->assertSessionHasNoErrors();
        $this->assertSame(['AC repair', 'Heating', 'Install'], CustomField::where('name', 'Service needed')->firstOrFail()->options, 'trimmed, no blanks, no repeats');
        $this->assertSame(range(1, 5), CustomField::orderBy('id')->pluck('position')->all());

        $this->addField('postcode', 'text')->assertSessionHasErrors('name');
        $this->addField('x', 'text')->assertSessionHasErrors('name');
        $this->addField(str_repeat('n', 41), 'text')->assertSessionHasErrors('name');
        $this->addField('Weird', 'colour')->assertSessionHasErrors('kind');
        $this->addField('List', 'choice', 'Only one')->assertSessionHasErrors('options');
        $this->addField('List2', 'choice', '')->assertSessionHasErrors('options');
        $this->addField('List3', 'choice', implode("\n", range(1, 21)))->assertSessionHasErrors('options');
        $this->addField('List4', 'choice', "a\n".str_repeat('x', 41))->assertSessionHasErrors('options');
        $this->addField('Arr', 'text', '')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/settings/fields', ['name' => ['a'], 'kind' => ['b']])->assertSessionHasErrors(['name', 'kind']);
        $this->assertSame(6, CustomField::count());

        $this->actingAs($this->manager)->get('/settings/fields')->assertForbidden();
        $this->addField('Sneaky', 'text', '', $this->manager)->assertForbidden();
        $this->addField('Sneaky', 'text', '', $this->member)->assertForbidden();
        $this->actingAs($this->admin)->get('/settings/fields')->assertOk()->assertSee('Service needed')->assertSee('AC repair, Heating, Install')->assertSee('6 of 15');
    }

    public function test_a_workspace_holds_fifteen_fields_and_a_field_can_be_renamed_but_not_retyped(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            CustomField::create(['name' => "Field {$i}", 'kind' => 'text', 'position' => $i]);
        }
        $this->addField('Sixteenth', 'text')->assertSessionHas('error', fn ($m) => str_contains($m, 'at most 15'));
        $f = CustomField::where('name', 'Field 3')->first();
        $this->actingAs($this->admin)->put("/settings/fields/{$f->id}", ['name' => 'Renamed', 'kind' => 'number'])->assertRedirect('/settings/fields');
        $this->assertSame(['Renamed', 'text'], [$f->fresh()->name, $f->fresh()->kind], 'the kind never changes');
        $this->actingAs($this->admin)->put("/settings/fields/{$f->id}", ['name' => 'field 4'])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->put("/settings/fields/{$f->id}", ['name' => 'RENAMED'])->assertSessionHasNoErrors();
    }

    public function test_details_are_checked_per_kind_stored_cleanly_and_the_history_names_fields_not_values(): void
    {
        $this->addField('Postcode', 'text');
        $this->addField('Budget', 'number');
        $this->addField('Install date', 'date');
        $this->addField('Has pets', 'yes_no');
        $this->addField('Service needed', 'choice', "AC repair\nHeating");
        [$pc, $budget, $date, $pets, $service] = CustomField::orderBy('id')->get()->all();
        $lead = $this->lead('Emma', $this->sam);
        $save = fn (array $v, ?User $as = null) => $this->actingAs($as ?? $this->member)->post("/leads/{$lead->uuid}/details", ['custom' => $v]);

        $save([$pc->id => '  SW1A   1AA ', $budget->id => '1,250.5', $date->id => '2026-12-31', $pets->id => 'yes', $service->id => 'Heating'])->assertSessionHas('status', 'Details saved.');
        $this->assertSame([(string) $pc->id => 'SW1A 1AA', (string) $budget->id => '1250.5', (string) $date->id => '2026-12-31', (string) $pets->id => '1', (string) $service->id => 'Heating'], $lead->fresh()->custom);
        $event = $lead->events()->where('type', 'details_updated')->firstOrFail();
        $this->assertSame('Mona Member updated: Postcode, Budget, Install date, Has pets, Service needed.', $event->message);
        $this->assertStringNotContainsString('SW1A', $event->message);

        $save([$pc->id => 'SW1A 1AA', $budget->id => '1250.5', $date->id => '2026-12-31', $pets->id => '1', $service->id => 'Heating'])->assertSessionHas('status', 'Nothing changed.');
        $this->assertSame(1, $lead->events()->where('type', 'details_updated')->count());

        foreach ([[$budget->id, 'abc'], [$budget->id, '1.23456'], [$budget->id, '1e5'], [$date->id, '2026-02-30'], [$date->id, '31/12/2026'], [$service->id, 'Cooling'], [$pets->id, 'maybe'], [$pc->id, str_repeat('x', 201)], [$pc->id, ['a']]] as [$id, $bad]) {
            $save([$pc->id => 'Keep', $id => $bad])->assertSessionHasErrors("custom.{$id}");
        }
        $this->assertSame('SW1A 1AA', $lead->fresh()->custom[(string) $pc->id], 'a mistake saves nothing at all');

        $save([$pc->id => '', $budget->id => '', $date->id => '', $pets->id => '', $service->id => ''])->assertSessionHas('status', 'Details saved.');
        $this->assertNull($lead->fresh()->custom, 'empty clears every value');
        $save([], User::factory()->viewer()->create())->assertForbidden();
    }

    public function test_the_lead_page_shows_inputs_to_those_who_work_it_and_values_to_viewers(): void
    {
        $this->actingAs($this->member)->get('/leads/'.$this->lead('Nofields')->uuid.'/focus')->assertOk()->assertDontSee('aria-label="Details"', false);

        $this->addField('Service needed', 'choice', "AC repair\nHeating");
        $f = CustomField::firstOrFail();
        $lead = $this->lead('Emma', $this->sam, ['custom' => [(string) $f->id => 'Heating']]);
        $page = $this->actingAs($this->member)->get("/leads/{$lead->uuid}/focus")->assertOk();
        $page->assertSee('Service needed')->assertSee('Save details')->assertSee('<option value="Heating" selected>', false);

        $f->update(['options' => ['AC repair', 'Install']]);   // Heating was removed from the list
        $this->actingAs($this->member)->get("/leads/{$lead->uuid}/focus")->assertOk()->assertSee('Heating (no longer in the list)');

        $this->actingAs(User::factory()->viewer()->create())->get("/leads/{$lead->uuid}/focus")->assertOk()->assertSee('Heating')->assertDontSee('Save details');
    }

    public function test_deleting_a_field_clears_its_values_from_every_lead_and_only_in_this_workspace(): void
    {
        $this->addField('Postcode', 'text');
        $this->addField('Budget', 'number');
        [$pc, $budget] = CustomField::orderBy('id')->get()->all();
        $a = $this->lead('Alma', null, ['custom' => [(string) $pc->id => 'X1', (string) $budget->id => '10']]);
        $b = $this->lead('Boris', null, ['custom' => [(string) $pc->id => 'X2']]);
        $c = $this->lead('Cleo');
        $other = $this->makeWorkspace('Other customer');
        $theirs = $this->inWorkspace($other, fn () => Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source('o4')->id, 'first_name' => 'Theirs', 'received_at' => now(), 'status' => 'synced', 'custom' => [(string) $pc->id => 'KEEP']]));

        $this->actingAs($this->admin)->delete("/settings/fields/{$pc->id}")->assertRedirect('/settings/fields')->assertSessionHas('status', fn ($m) => str_contains($m, 'cleared from 2 leads'));
        $this->assertSame([(string) $budget->id => '10'], $a->fresh()->custom);
        $this->assertNull($b->fresh()->custom, 'the last value gone leaves nothing behind');
        $this->assertNull($c->fresh()->custom);
        $this->inWorkspace($other, fn () => $this->assertSame([(string) $pc->id => 'KEEP'], Lead::firstOrFail()->custom));
        $this->assertSame(1, CustomField::count());
        $this->assertTrue(AuditLog::where('action', 'custom_field.deleted')->where('meta->leads_cleared', 2)->exists());
        $this->actingAs($this->manager)->delete("/settings/fields/{$budget->id}")->assertForbidden();
    }

    public function test_the_export_gets_one_column_per_field_and_a_formula_like_name_is_made_safe(): void
    {
        $this->addField('Budget', 'number');
        $this->addField('=HYPERLINK("x")', 'text');
        [$budget, $evil] = CustomField::orderBy('id')->get()->all();
        $this->lead('Emma', $this->sam, ['custom' => [(string) $budget->id => '99.5', (string) $evil->id => '=cmd|calc']]);

        $csv = $this->actingAs($this->manager)->get('/leads/export')->assertOk()->streamedContent();
        $rows = array_map('str_getcsv', array_filter(explode("\n", trim($csv))));
        $this->assertSame('custom: Budget', $rows[0][count(\App\Http\Controllers\LeadExportController::COLUMNS)]);
        $this->assertSame('99.5', $rows[1][count(\App\Http\Controllers\LeadExportController::COLUMNS)]);
        $this->assertStringStartsNotWith('=', $rows[0][count(\App\Http\Controllers\LeadExportController::COLUMNS) + 1], 'a header that looks like a formula is neutralised');
        $this->assertStringStartsNotWith('=', $rows[1][count(\App\Http\Controllers\LeadExportController::COLUMNS) + 1]);
    }

    public function test_a_privacy_request_covers_the_fields(): void
    {
        $this->addField('Postcode', 'text');
        $f = CustomField::firstOrFail();
        $lead = $this->lead('Emma', $this->sam, ['custom' => [(string) $f->id => 'SW1A 1AA']]);

        $p = app(PersonData::class);
        $id = $p->parse($lead->email);
        $found = $p->find($id);
        $this->assertSame(['Postcode' => 'SW1A 1AA'], $p->export($id, $found)['leads'][0]['details']);

        $p->erase($id, $found, $this->admin);
        $this->assertNull($lead->fresh()->custom);
    }
}
