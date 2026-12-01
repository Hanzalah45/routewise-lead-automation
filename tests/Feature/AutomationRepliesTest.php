<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use App\Services\Messaging\ConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The "customer replied" and "no reply for N hours" automation triggers. */
class AutomationRepliesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->admin = User::factory()->admin()->create();
    }

    private function automation(string $trigger, array $conditions = [], array $override = []): Automation
    {
        return Automation::create($override + ['name' => 'Rule '.Str::random(4), 'enabled' => true, 'trigger' => $trigger, 'conditions' => $conditions,
            'actions' => [['type' => 'add_note', 'body' => 'Automation ran']]]);
    }

    private function lead(array $o = []): Lead
    {
        $this->webhook($this->source(), $this->goodLead($o))->assertCreated();

        return Lead::latest('id')->firstOrFail();
    }

    private function wrote(Lead $lead, int $hoursAgo, string $direction = 'out'): Message
    {
        $m = Message::create(['lead_id' => $lead->id, 'direction' => $direction, 'channel' => 'whatsapp', 'kind' => $direction === 'out' ? 'manual' : 'inbound', 'body' => 'Hello', 'status' => $direction === 'out' ? 'sent' : 'received', 'sender' => 'x']);
        DB::table('messages')->where('id', $m->id)->update(['created_at' => now()->subHours($hoursAgo)]);

        return $m->fresh();
    }

    // ---- the customer replies

    public function test_a_reply_by_whatsapp_or_email_runs_a_replied_automation_once_per_reply(): void
    {
        $this->automation('lead.replied');
        $lead = $this->lead();
        $conversations = app(ConversationService::class);

        $conversations->recordInbound($lead, 'Yes please, tomorrow works');
        $this->assertSame(1, AutomationRun::count());
        $this->assertSame(1, Activity::where('kind', 'note')->where('body', 'Automation ran')->count());

        $conversations->recordInboundEmail($lead->refresh(), 'priya@bright.example', 'Re: your enquiry', 'Thanks, see you then');
        $this->assertSame(2, AutomationRun::count(), 'each reply is its own event');
    }

    public function test_a_stop_message_does_not_count_as_a_reply_and_conditions_still_apply(): void
    {
        $this->automation('lead.replied', [['field' => 'tier', 'op' => 'eq', 'value' => 'cold']]);
        $lead = $this->lead();   // a hot lead
        app(ConversationService::class)->recordInbound($lead, 'Thanks');
        $this->assertSame(0, AutomationRun::count(), 'the condition does not hold for a hot lead');

        $this->automation('lead.replied', [], ['name' => 'Any reply']);
        app(ConversationService::class)->recordInbound($lead->refresh(), 'STOP');
        $this->assertSame(0, AutomationRun::count(), 'STOP withdraws consent, it is not a reply to act on');
    }

    // ---- no reply for N hours

    public function test_the_hourly_check_runs_the_automation_for_a_lead_that_stayed_silent_long_enough_and_only_once(): void
    {
        $a = $this->automation('lead.no_reply', [['field' => 'hours_waiting', 'op' => 'gte', 'value' => '48']]);
        $silent = $this->lead(['email' => 'silent@bright.example', 'phone' => '+447000000011']);
        $this->wrote($silent, 49);
        $recent = $this->lead(['email' => 'recent@bright.example', 'phone' => '+447000000012']);
        $this->wrote($recent, 5);
        $answered = $this->lead(['email' => 'answered@bright.example', 'phone' => '+447000000013']);
        $this->wrote($answered, 60);
        $this->wrote($answered, 2, 'in');
        $untouched = $this->lead(['email' => 'untouched@bright.example', 'phone' => '+447000000014']);

        $this->artisan('automations:no-reply')->assertSuccessful();

        $this->assertSame(['Lead '.$silent->id], AutomationRun::where('automation_id', $a->id)->pluck('subject')->all(), 'only the lead that has waited 48 hours for an answer');

        $this->artisan('automations:no-reply')->assertSuccessful();
        $this->assertSame(1, AutomationRun::count(), 'the same silence is handled once');

        $this->wrote($silent, 50);   // we wrote again, and they are silent again
        $this->artisan('automations:no-reply')->assertSuccessful();
        $this->assertSame(2, AutomationRun::count(), 'a new message from us starts a new wait');
    }

    public function test_closed_opted_out_and_held_leads_are_left_alone_and_a_disabled_rule_does_nothing(): void
    {
        $a = $this->automation('lead.no_reply', [['field' => 'hours_waiting', 'op' => 'gte', 'value' => '24']]);
        $closed = $this->lead(['email' => 'c@bright.example', 'phone' => '+447000000021']);
        $this->wrote($closed, 30);
        $closed->update(['closed_at' => now(), 'closed_reason' => 'other']);
        $optedOut = $this->lead(['email' => 'o@bright.example', 'phone' => '+447000000022']);
        $this->wrote($optedOut, 30);
        $optedOut->update(['consent' => false]);

        $this->artisan('automations:no-reply')->assertSuccessful();
        $this->assertSame(0, AutomationRun::count());

        $open = $this->lead(['email' => 'p@bright.example', 'phone' => '+447000000023']);
        $this->wrote($open, 30);
        $a->update(['enabled' => false]);
        $this->artisan('automations:no-reply')->assertSuccessful();
        $this->assertSame(0, AutomationRun::count());
    }

    public function test_a_no_reply_rule_must_say_how_many_hours_and_the_hours_fact_only_fits_that_trigger(): void
    {
        $base = ['name' => 'Chase quiet leads', 'enabled' => '1', 'actions' => [['type' => 'add_note', 'body' => 'Chase']]];
        $post = fn (array $extra) => $this->actingAs($this->admin)->post('/automations', $extra + $base);

        $post(['trigger' => 'lead.no_reply', 'conditions' => []])->assertSessionHasErrors('conditions');
        $post(['trigger' => 'lead.no_reply', 'conditions' => [['field' => 'hours_waiting', 'op' => 'gte', 'value' => '0']]])->assertSessionHasErrors('conditions');
        $post(['trigger' => 'lead.no_reply', 'conditions' => [['field' => 'hours_waiting', 'op' => 'gte', 'value' => '9999']]])->assertSessionHasErrors('conditions');
        $post(['trigger' => 'lead.no_reply', 'conditions' => [['field' => 'hours_waiting', 'op' => 'lte', 'value' => '5']]])->assertSessionHasErrors('conditions');
        $post(['trigger' => 'lead.replied', 'conditions' => [['field' => 'hours_waiting', 'op' => 'gte', 'value' => '5']]])->assertSessionHasErrors('conditions');
        $this->assertSame(0, Automation::count());

        $post(['trigger' => 'lead.no_reply', 'conditions' => [['field' => 'hours_waiting', 'op' => 'gte', 'value' => '72']]])->assertSessionHasNoErrors()->assertRedirect();
        $post(['name' => 'When they reply', 'trigger' => 'lead.replied', 'conditions' => []])->assertSessionHasNoErrors();
        $this->assertSame(2, Automation::count());
        $this->assertStringContainsString('has not replied for a number of hours', Automation::where('trigger', 'lead.no_reply')->firstOrFail()->summary());
    }
}
