<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\Setting;
use App\Models\User;
use App\Services\Engage\SlaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Who is alerted, and where, at each step: the defaults, the saved choices, and what they do to real leads. */
class AlertRulesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-03 10:00:00');
        $this->seedScoring();
        $this->owner('Sam Turner');
        $this->owner('Dan Cole');
        $this->admin = User::factory()->admin()->create();
        $this->agent = User::factory()->agent()->create(['name' => 'James Webster']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lead(): Lead
    {
        $this->webhook($this->source(), $this->goodLead())->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    private function payload(array $override = []): array
    {
        return array_replace_recursive([
            'arrived' => ['assignee' => 1, 'slack' => 'hot'],
            'missed_first' => ['assignee' => 1, 'manager' => 1, 'slack' => 'all'],
            'missed_second' => ['manager' => 1, 'slack' => 'all'],
            'reassign' => 1,
        ], $override);
    }

    private function save(array $override = []): void
    {
        $this->actingAs($this->admin)->put('/alerts', $this->payload($override))->assertRedirect('/alerts')->assertSessionHas('status');
    }

    private function miss(int $minutes = 6): void
    {
        Carbon::setTestNow(now()->addMinutes($minutes));
        app(SlaService::class)->checkDue();
    }

    private function mails(string $to): int
    {
        return OutboxMessage::where('channel', 'email')->where('recipient', $to)->count();
    }

    public function test_with_nothing_saved_the_alerts_are_what_they_always_were(): void
    {
        $lead = $this->lead();

        $this->assertSame(1, OutboxMessage::where('channel', 'slack')->where('recipient', '#sales-hot-leads')->count());
        $this->assertSame(1, $this->mails($lead->owner->email));
        $this->assertSame(0, $this->mails('manager@routewise.test'));
    }

    public function test_a_saved_plan_decides_who_is_told_when_a_lead_arrives(): void
    {
        $this->save(['arrived' => ['assignee' => 0, 'manager' => 1, 'users' => [$this->agent->id], 'slack' => 'off']]);
        $lead = $this->lead();

        $this->assertSame(0, $this->mails($lead->owner->email), 'the owner was switched off');
        $this->assertSame(1, $this->mails('manager@routewise.test'));
        $this->assertSame(1, $this->mails($this->agent->email));
        $this->assertSame(0, OutboxMessage::where('channel', 'slack')->count());
        $this->assertStringContainsString("was assigned to {$lead->owner->name}", OutboxMessage::where('recipient', $this->agent->email)->value('body'));
    }

    public function test_slack_can_be_told_about_every_new_lead(): void
    {
        $this->save(['arrived' => ['slack' => 'all']]);
        $this->lead();

        $this->assertSame(1, OutboxMessage::where('channel', 'slack')->count());
    }

    public function test_one_person_listed_twice_gets_one_email(): void
    {
        Setting::put('sla.manager_email', $this->agent->email);
        $this->save(['arrived' => ['assignee' => 0, 'manager' => 1, 'users' => [$this->agent->id], 'slack' => 'off']]);
        $this->lead();

        $this->assertSame(1, $this->mails($this->agent->email));
    }

    public function test_switching_reassign_off_keeps_the_lead_with_its_owner_and_still_alerts(): void
    {
        $this->save(['reassign' => 0, 'missed_first' => ['previous' => 1]]);
        $lead = $this->lead();
        $owner = $lead->owner_id;
        $this->miss();

        $lead->refresh();
        $this->assertSame([$owner, 'breached', 1], [$lead->owner_id, $lead->sla_status, $lead->escalation_level]);
        $this->assertStringContainsString('switched off', $lead->events->firstWhere('type', 'escalated')->message);
        $this->assertSame(1, OutboxMessage::where('subject', 'like', 'No first contact yet%')->count());
        $this->assertSame(0, OutboxMessage::where('subject', 'like', 'Escalated lead%')->count());
        $this->assertSame(0, OutboxMessage::where('subject', 'like', 'Lead moved away%')->count());
        $this->assertSame(1, OutboxMessage::where('recipient', 'manager@routewise.test')->where('subject', 'like', 'Deadline missed%')->count());
    }

    public function test_the_previous_owner_can_be_told_when_the_lead_moves(): void
    {
        $this->save(['missed_first' => ['previous' => 1]]);
        $lead = $this->lead();
        $first = $lead->owner;
        $this->miss();

        $this->assertNotSame($first->id, $lead->refresh()->owner_id);
        $this->assertSame(1, OutboxMessage::where('recipient', $first->email)->where('subject', 'like', 'Lead moved away%')->count());
    }

    public function test_the_second_miss_goes_where_it_was_sent(): void
    {
        $this->save(['missed_second' => ['manager' => 0, 'users' => [$this->agent->id], 'slack' => 'off']]);
        $this->lead();
        $this->miss();
        $this->miss(120);

        $this->assertSame(1, OutboxMessage::where('recipient', $this->agent->email)->where('subject', 'like', 'Still unanswered%')->count());
        $this->assertSame(0, OutboxMessage::where('recipient', 'manager@routewise.test')->where('subject', 'like', 'Still unanswered%')->count());
        $this->assertSame(0, OutboxMessage::where('channel', 'slack')->where('subject', 'like', 'Still unanswered%')->count());
    }

    public function test_everyone_can_read_the_page_and_only_admins_can_change_it(): void
    {
        $this->actingAs($this->agent)->get('/alerts')->assertOk()->assertSee('Read-only')->assertSee('A new lead arrives');
        $this->actingAs($this->agent)->put('/alerts', $this->payload())->assertForbidden();
        $this->actingAs($this->admin)->get('/alerts')->assertOk()->assertDontSee('Read-only')->assertSee('Saved settings')->assertSee('Not sending yet')->assertSee('Save alerts');
    }

    public function test_the_settings_hub_links_to_the_page(): void
    {
        $this->actingAs($this->admin)->get('/settings')->assertOk()->assertSee('/alerts', false);
    }

    public function test_a_person_outside_the_workspace_or_a_wrong_choice_is_refused(): void
    {
        $other = $this->makeWorkspace();
        $stranger = $this->inWorkspace($other, fn () => User::factory()->agent()->create());

        $this->actingAs($this->admin)->put('/alerts', $this->payload(['arrived' => ['users' => [$stranger->id]]]))->assertSessionHasErrors('arrived.users.0');
        $this->actingAs($this->admin)->put('/alerts', $this->payload(['missed_first' => ['slack' => 'hot']]))->assertSessionHasErrors('missed_first.slack');
        $this->actingAs($this->admin)->put('/alerts', $this->payload(['arrived' => ['users' => ['x']]]))->assertSessionHasErrors('arrived.users.0');
    }

    public function test_a_page_summary_reads_in_plain_words(): void
    {
        $this->save(['arrived' => ['assignee' => 1, 'manager' => 1, 'users' => [$this->agent->id], 'slack' => 'hot']]);

        $this->actingAs($this->admin)->get('/alerts')->assertOk()
            ->assertSee('An email goes to the assigned owner, the manager address and James Webster.', false)
            ->assertSee('Hot leads are also posted to Slack.');
    }

    public function test_an_owner_with_no_login_can_be_picked_to_be_told(): void
    {
        $dan = \App\Models\Owner::where('name', 'Dan Cole')->firstOrFail();
        $this->save(['arrived' => ['assignee' => 0, 'owners' => [$dan->id], 'slack' => 'off']]);

        $this->actingAs($this->admin)->get('/alerts')->assertOk()->assertSee('Dan Cole')->assertSee('Gets leads, no sign-in')
            ->assertSee('An email goes to Dan Cole.');

        $lead = $this->lead();

        $this->assertSame(1, $this->mails($dan->email), 'Dan is told once, whether or not the lead is his');
        if ($lead->owner_id !== $dan->id) {
            $this->assertSame(0, $this->mails($lead->owner->email), 'the assigned owner was switched off');
        }
    }

    public function test_a_paused_owner_or_an_unknown_one_cannot_be_picked(): void
    {
        $paused = $this->owner('Paused Pat', null, null, 20, false);
        $this->actingAs($this->admin)->get('/alerts')->assertOk()->assertDontSee('Paused Pat');
        $this->actingAs($this->admin)->put('/alerts', $this->payload(['arrived' => ['owners' => [$paused->id]]]))->assertSessionHasErrors('arrived.owners.0');
        $this->actingAs($this->admin)->put('/alerts', $this->payload(['arrived' => ['owners' => [999999]]]))->assertSessionHasErrors('arrived.owners.0');
    }

    public function test_an_owner_who_is_also_a_login_is_listed_once(): void
    {
        $this->owner('James Webster')->update(['user_id' => $this->agent->id]);

        $html = $this->actingAs($this->admin)->get('/alerts')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'name="arrived[users][]"'), 'the two logins');
        $this->assertSame(2, substr_count($html, 'name="arrived[owners][]"'), 'Sam and Dan only: James already appears as a login');
    }

    public function test_the_owners_list_flags_a_person_with_no_login(): void
    {
        $this->owner('Linked Leah')->update(['user_id' => $this->agent->id]);

        $html = $this->actingAs($this->admin)->get('/owners')->assertOk()->assertSee('No login linked')->getContent();

        $this->assertSame(2, substr_count($html, 'No login linked'), 'Sam and Dan only, not the linked person');
    }

    public function test_a_new_lead_step_with_nothing_ticked_says_so(): void
    {
        $this->save(['arrived' => ['assignee' => 0, 'slack' => 'off']]);

        $this->actingAs($this->admin)->get('/alerts')->assertOk()->assertSee('Nobody is alerted at this step.');
    }

    public function test_the_deadline_steps_must_tell_somebody(): void
    {
        $none = ['assignee' => 0, 'previous' => 0, 'manager' => 0, 'users' => [], 'owners' => [], 'slack' => 'off'];

        $this->actingAs($this->admin)->put('/alerts', $this->payload(['missed_first' => $none]))->assertSessionHasErrors('missed_first.assignee');
        $this->actingAs($this->admin)->put('/alerts', $this->payload(['missed_second' => $none]))->assertSessionHasErrors('missed_second.assignee');
    }

    public function test_when_everyone_chosen_is_gone_the_manager_address_is_told_and_the_history_says_so(): void
    {
        $dan = \App\Models\Owner::where('name', 'Dan Cole')->firstOrFail();
        $this->save(['reassign' => 0, 'missed_first' => ['assignee' => 0, 'manager' => 0, 'owners' => [$dan->id], 'slack' => 'off']]);
        $lead = $this->lead();
        $dan->update(['active' => false]);   // paused after being chosen
        $this->miss();

        $this->assertSame(1, OutboxMessage::where('recipient', 'manager@routewise.test')->where('subject', 'like', 'Deadline missed%')->count());
        $note = $lead->refresh()->events->firstWhere('type', 'alerts_queued')->message;
        $this->assertStringContainsString('safety net', $note);
        $this->assertStringContainsString('queued', $note);
        $this->assertStringNotContainsString('delivered', str_replace('delivery is shown', '', $note));
    }

    public function test_with_no_other_owner_the_person_who_keeps_the_lead_is_still_told(): void
    {
        \App\Models\Owner::where('name', 'Dan Cole')->firstOrFail()->update(['active' => false]);
        $lead = $this->lead();
        $this->miss();

        $this->assertSame($lead->owner_id, $lead->refresh()->owner_id, 'nobody else was free');
        $this->assertSame(1, OutboxMessage::where('recipient', $lead->owner->email)->where('subject', 'like', 'No first contact yet%')->count());
        $this->assertStringContainsString('No other owner', $lead->events->firstWhere('type', 'escalated')->message);
        $this->assertStringNotContainsString('manager was alerted', $lead->events->firstWhere('type', 'escalated')->message);
    }

    public function test_the_history_never_claims_an_alert_that_was_not_queued(): void
    {
        $this->save(['missed_first' => ['assignee' => 0, 'manager' => 0, 'users' => [$this->agent->id], 'slack' => 'off']]);
        $lead = $this->lead();
        $this->miss();

        $note = $lead->refresh()->events->firstWhere('type', 'alerts_queued')->message;
        $this->assertStringContainsString('James Webster', $note);
        $this->assertStringNotContainsString('manager', $note);
        $this->assertSame(0, OutboxMessage::where('recipient', 'manager@routewise.test')->where('subject', 'like', 'Deadline missed%')->count());
    }

    public function test_the_same_alert_is_never_queued_twice_for_a_lead(): void
    {
        $lead = $this->lead();
        $before = OutboxMessage::where('lead_id', $lead->id)->count();

        app(\App\Services\Engage\AlertDispatcher::class)->arrived($lead->refresh());

        $this->assertSame($before, OutboxMessage::where('lead_id', $lead->id)->count());
    }

    public function test_an_owner_of_another_workspace_can_be_neither_picked_nor_told(): void
    {
        $other = $this->makeWorkspace();
        $stranger = $this->inWorkspace($other, fn () => \App\Models\Owner::create(['name' => 'Stranger Sue', 'email' => 'sue@other.example', 'capacity_per_day' => 5, 'active' => true]));

        $this->actingAs($this->admin)->put('/alerts', $this->payload(['arrived' => ['owners' => [$stranger->id]]]))->assertSessionHasErrors('arrived.owners.0');

        Setting::put('alerts.arrived', json_encode(['assignee' => true, 'previous' => false, 'manager' => false, 'users' => [], 'owners' => [$stranger->id], 'slack' => 'off']));
        $this->lead();
        $this->assertSame(0, $this->mails('sue@other.example'), 'the alert plan is this workspace only');
    }

    public function test_an_invalid_manager_address_is_flagged_and_never_queued(): void
    {
        Setting::put('sla.manager_email', 'not-an-email');
        $this->save(['arrived' => ['manager' => 1]]);

        $this->actingAs($this->admin)->get('/alerts')->assertOk()->assertSee('Check this before relying on these alerts')->assertSee('not a valid email');
        $this->lead();
        $this->assertSame(0, $this->mails('not-an-email'));
    }

    public function test_a_person_who_left_is_flagged_and_dropped_when_saved(): void
    {
        $this->save(['arrived' => ['users' => [$this->agent->id]]]);
        \App\Models\WorkspaceUser::where('user_id', $this->agent->id)->update(['status' => 'revoked']);

        $this->actingAs($this->admin)->get('/alerts')->assertOk()->assertSee('who left the workspace or were paused');
        $this->lead();
        $this->assertSame(0, $this->mails($this->agent->email), 'a removed member is never told');
    }

    public function test_saving_is_written_to_the_audit_log(): void
    {
        $this->save();

        $this->assertSame(1, \App\Models\AuditLog::where('action', 'alerts.updated')->count());
        $this->actingAs($this->admin)->get(route('audit.index'))->assertOk();
    }

    public function test_viewers_do_not_see_the_manager_address_but_admins_do(): void
    {
        $this->actingAs($this->agent)->get('/alerts')->assertOk()->assertDontSee('manager@routewise.test');
        $this->actingAs($this->admin)->get('/alerts')->assertOk()->assertSee('manager@routewise.test');
    }

    public function test_the_page_shows_what_happened_to_recent_alerts(): void
    {
        $this->lead();
        OutboxMessage::query()->limit(1)->update(['status' => 'failed']);

        $this->actingAs($this->admin)->get('/alerts')->assertOk()->assertSee('Alerts of the last 24 hours')->assertSee('1 failed');
    }
}
