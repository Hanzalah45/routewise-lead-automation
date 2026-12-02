<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\User;
use App\Services\Automation\ConditionEvaluator;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Rule-based automations: they act only inside the workspace's own CRM, are recorded, idempotent, loop-safe and never break intake. */
class AutomationTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->owner('Sam Turner');
        $this->admin = User::factory()->admin()->create();
    }

    private function automation(array $override = []): Automation
    {
        return Automation::create($override + [
            'name' => 'Call hot leads', 'enabled' => true, 'trigger' => 'lead.synced',
            'conditions' => [['field' => 'tier', 'op' => 'eq', 'value' => 'hot']],
            'actions' => [['type' => 'create_task', 'body' => 'Call this lead', 'due_in_hours' => 2]],
        ]);
    }

    private function intake(array $override = []): Lead
    {
        $this->webhook($this->source(), $this->goodLead($override))->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    // ------------------------------------------------------------------ running

    public function test_a_matching_automation_creates_a_task_on_the_deal_and_records_the_run(): void
    {
        $this->automation();

        $lead = $this->intake();

        $this->assertSame('hot', $lead->tier);
        $task = Activity::where('kind', 'task')->sole();
        $this->assertSame('Call this lead', $task->body);
        $this->assertSame(Deal::sole()->id, $task->deal_id);
        $this->assertEqualsWithDelta(2 * 3600, $task->due_at->diffInSeconds(now(), true), 120);
        $this->assertNull($task->user_id, 'A task made by an automation has no person behind it');

        $run = AutomationRun::sole();
        $this->assertSame('ok', $run->status);
        $this->assertStringContainsString('Task created', $run->message);
    }

    public function test_a_condition_that_does_not_hold_does_nothing_and_leaves_no_run(): void
    {
        $this->automation(['conditions' => [['field' => 'tier', 'op' => 'eq', 'value' => 'cold']]]);

        $this->intake();

        $this->assertSame(0, Activity::where('kind', 'task')->count());
        $this->assertSame(0, AutomationRun::count());
    }

    public function test_a_disabled_automation_does_not_run(): void
    {
        $this->automation(['enabled' => false]);

        $this->intake();

        $this->assertSame(0, AutomationRun::count());
    }

    public function test_an_automation_runs_once_per_event_even_if_the_event_repeats(): void
    {
        $automation = $this->automation();
        $lead = $this->intake();

        app(\App\Services\Automation\AutomationRunner::class)->dispatch('lead.synced', $lead->refresh(), "lead:{$lead->id}:synced");

        $this->assertSame(1, AutomationRun::where('automation_id', $automation->id)->count());
        $this->assertSame(1, Activity::where('kind', 'task')->count());
    }

    public function test_a_failing_automation_never_stops_the_lead_from_being_saved(): void
    {
        $this->automation(['actions' => [['type' => 'assign_owner', 'owner_id' => 999999]]]);

        $lead = $this->intake();

        $this->assertSame('synced', $lead->status);
        $this->assertSame('failed', AutomationRun::sole()->status);
        $this->assertStringContainsString('no longer exists', AutomationRun::sole()->message);
    }

    public function test_an_action_without_a_crm_record_is_skipped_not_failed(): void
    {
        $this->automation(['trigger' => 'lead.escalated', 'conditions' => []]);
        $lead = $this->intake();   // saved natively, so we point the lead at records that do not exist
        $lead->update(['crm_contact_id' => 'gone', 'crm_deal_id' => 'gone']);

        app(\App\Services\Automation\AutomationRunner::class)->dispatch('lead.escalated', $lead->refresh(), "lead:{$lead->id}:escalated:1");

        $this->assertSame('skipped', AutomationRun::sole()->status);
    }

    public function test_assigning_an_owner_updates_the_contact_and_the_deal(): void
    {
        $other = Owner::create(['name' => 'Emma Anderson', 'email' => 'emma@routewise.test', 'capacity_per_day' => 5, 'active' => true]);
        $this->automation(['conditions' => [], 'actions' => [['type' => 'assign_owner', 'owner_id' => $other->id]]]);

        $this->intake();

        $this->assertSame($other->id, Deal::sole()->owner_id);
        $this->assertSame($other->id, Contact::sole()->owner_id);
    }

    public function test_a_deal_stage_automation_fires_on_a_move_and_two_automations_cannot_loop(): void
    {
        $pipeline = app(PipelineProvisioner::class)->ensureDefault();
        $stages = $pipeline->stages->keyBy('name');
        // A: when a deal reaches Proposal, add a note.  B: when a deal reaches Won, move it back to Negotiation (would loop with itself).
        $this->automation(['name' => 'Note proposals', 'trigger' => 'deal.stage_changed', 'conditions' => [['field' => 'stage_name', 'op' => 'eq', 'value' => 'Proposal']], 'actions' => [['type' => 'add_note', 'body' => 'Proposal sent, follow up in 3 days']]]);
        $this->automation(['name' => 'Bounce won', 'trigger' => 'deal.stage_changed', 'conditions' => [['field' => 'stage_kind', 'op' => 'eq', 'value' => 'won']], 'actions' => [['type' => 'move_deal_stage', 'stage_id' => $stages['Negotiation']->id]]]);
        $deal = Deal::create(['pipeline_id' => $pipeline->id, 'stage_id' => $stages['New']->id, 'name' => 'Deal', 'status' => 'open']);
        $mover = User::factory()->agent()->create();
        $this->actingAs($mover);

        $this->post("/deals/{$deal->uuid}/move", ['stage_id' => $stages['Proposal']->id]);
        $this->assertTrue(Activity::where('deal_id', $deal->id)->where('body', 'Proposal sent, follow up in 3 days')->exists());

        $this->post("/deals/{$deal->uuid}/move", ['stage_id' => $stages['Won']->id]);
        $this->assertSame('Negotiation', $deal->refresh()->stage->name, 'The automation moved the deal');
        $this->assertSame(1, AutomationRun::whereHas('automation', fn ($q) => $q->where('name', 'Bounce won'))->count(), 'Its own move did not trigger it again');
    }

    // ------------------------------------------------------------------ conditions

    public function test_condition_operators_and_missing_facts(): void
    {
        $e = app(ConditionEvaluator::class);
        $facts = ['tier' => 'Hot', 'score' => 72, 'country' => null];

        $this->assertTrue($e->matches([['field' => 'tier', 'op' => 'eq', 'value' => 'hot']], $facts));
        $this->assertTrue($e->matches([['field' => 'score', 'op' => 'gte', 'value' => '70'], ['field' => 'score', 'op' => 'lte', 'value' => '80']], $facts));
        $this->assertFalse($e->matches([['field' => 'score', 'op' => 'gte', 'value' => '90']], $facts));
        $this->assertFalse($e->matches([['field' => 'country', 'op' => 'eq', 'value' => 'DE']], $facts), 'A missing fact is never equal to anything');
        $this->assertFalse($e->matches([['field' => 'country', 'op' => 'gte', 'value' => '1']], $facts));
        $this->assertTrue($e->matches([['field' => 'country', 'op' => 'neq', 'value' => 'DE']], $facts));
        $this->assertFalse($e->matches([['field' => 'score', 'op' => 'gte', 'value' => 'abc']], $facts), 'A non-number never satisfies a numeric rule');
    }

    // ------------------------------------------------------------------ management

    private function payload(array $override = []): array
    {
        return $override + [
            'name' => 'Follow up hot leads', 'trigger' => 'lead.synced', 'enabled' => '1',
            'conditions' => [['field' => 'tier', 'op' => 'eq', 'value' => 'hot'], ['field' => '', 'op' => 'eq', 'value' => '']],
            'actions' => [['type' => 'create_task', 'body' => 'Call now', 'due_in_hours' => 4], ['type' => '', 'body' => '']],
        ];
    }

    public function test_an_admin_can_create_edit_toggle_and_delete_an_automation_and_it_is_audited(): void
    {
        $this->actingAs($this->admin);

        $this->post('/automations', $this->payload())->assertSessionHasNoErrors()->assertRedirect(route('automations.index'));
        $automation = Automation::sole();
        $this->assertCount(1, $automation->conditions, 'Blank rows are dropped');
        $this->assertSame([['type' => 'create_task', 'body' => 'Call now', 'due_in_hours' => 4]], $automation->actions);
        $this->get('/automations')->assertOk()->assertSee('Follow up hot leads')->assertSee('create a task');

        $this->put("/automations/{$automation->id}", $this->payload(['name' => 'Renamed']))->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $automation->fresh()->name);

        $this->post("/automations/{$automation->id}/toggle");
        $this->assertFalse($automation->fresh()->enabled);

        $this->delete("/automations/{$automation->id}");
        $this->assertSame(0, Automation::count());
        foreach (['created', 'updated', 'disabled', 'deleted'] as $what) {
            $this->assertTrue(\App\Models\AuditLog::where('action', "automation.{$what}")->exists(), "audit: {$what}");
        }
    }

    public function test_validation_of_triggers_facts_operators_and_action_parameters(): void
    {
        $this->actingAs($this->admin);

        $this->post('/automations', $this->payload(['trigger' => 'nonsense']))->assertSessionHasErrors('trigger');
        $this->post('/automations', $this->payload(['conditions' => [['field' => 'stage_kind', 'op' => 'eq', 'value' => 'won']]]))->assertSessionHasErrors('conditions.0.field');   // a deal fact on a lead trigger
        $this->post('/automations', $this->payload(['conditions' => [['field' => 'score', 'op' => 'gte', 'value' => 'high']]]))->assertSessionHasErrors('conditions.0.value');
        $this->post('/automations', $this->payload(['actions' => []]))->assertSessionHasErrors('actions');
        $this->post('/automations', $this->payload(['actions' => [['type' => 'create_task', 'body' => '']]]))->assertSessionHasErrors('actions.0.type');
        $this->post('/automations', $this->payload(['actions' => [['type' => 'assign_owner']]]))->assertSessionHasErrors('actions.0.type');
        $this->post('/automations', $this->payload(['actions' => [['type' => 'send_email', 'body' => 'x']]]))->assertSessionHasErrors('actions.0.type');   // not an allowed action
        $this->assertSame(0, Automation::count());
    }

    public function test_forged_owner_and_stage_ids_from_another_workspace_are_refused(): void
    {
        $other = $this->makeWorkspace('Other');
        $foreignOwner = $this->inWorkspace($other, fn () => Owner::create(['name' => 'B', 'email' => 'b@b.example', 'capacity_per_day' => 5, 'active' => true]));
        $foreignStage = $this->inWorkspace($other, fn () => app(PipelineProvisioner::class)->ensureDefault()->stages->first());
        $this->actingAs($this->admin);

        $this->post('/automations', $this->payload(['actions' => [['type' => 'assign_owner', 'owner_id' => $foreignOwner->id]]]))->assertSessionHasErrors('actions.0.owner_id');
        $this->post('/automations', $this->payload(['actions' => [['type' => 'move_deal_stage', 'stage_id' => $foreignStage->id]]]))->assertSessionHasErrors('actions.0.stage_id');
    }

    public function test_members_and_viewers_can_read_but_not_change_automations_and_other_workspaces_are_invisible(): void
    {
        $automation = $this->automation();
        $other = $this->makeWorkspace('Other');
        $theirs = $this->inWorkspace($other, fn () => $this->automation(['name' => 'Their secret flow']));
        $member = User::factory()->agent()->create();
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($member)->get('/automations')->assertOk()->assertSee('Call hot leads')->assertDontSee('Their secret flow')->assertDontSee('New automation');
        $this->post('/automations', $this->payload())->assertForbidden();
        $this->post("/automations/{$automation->id}/toggle")->assertForbidden();
        $this->actingAs($viewer)->delete("/automations/{$automation->id}")->assertForbidden();

        $b = User::factory()->create();
        $other->addMember($b, 'admin');
        $b->forceFill(['current_workspace_id' => $other->id])->save();
        $this->actingAs($b)->get("/automations/{$automation->id}/edit")->assertNotFound();
        $this->post("/automations/{$automation->id}/toggle")->assertNotFound();
        $this->assertTrue($automation->fresh()->enabled);
        $this->assertNotNull($theirs);
    }

    public function test_the_plan_limits_how_many_automations_a_workspace_can_have(): void
    {
        $trial = $this->makeWorkspace('Trial', 'trial');
        $trial->forceFill(['trial_ends_at' => now()->addDays(5)])->save();
        $owner = User::factory()->create();
        $trial->addMember($owner, 'owner');
        $owner->forceFill(['current_workspace_id' => $trial->id])->save();
        $this->actingAs($owner);

        foreach (range(1, 3) as $i) {
            $this->post('/automations', $this->payload(['name' => "Flow {$i}"]))->assertSessionHasNoErrors()->assertRedirect(route('automations.index'));
        }
        $this->post('/automations', $this->payload(['name' => 'Flow 4']))->assertSessionHas('error');
        $this->assertSame(3, $this->inWorkspace($trial, fn () => Automation::count()));
    }

    public function test_the_summary_reads_as_a_sentence(): void
    {
        $this->assertSame('When a lead is saved to the CRM, and lead tier is hot: create a task.', $this->automation()->summary());
    }
}
