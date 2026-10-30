<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Message;
use App\Models\Owner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Leads typed in by a person, and the Hot/Warm/Cold label a person can set, kept apart from the calculated score. */
class ManualLeadTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->member = User::factory()->agent()->create();
        $this->owner('Sam Ortega');
    }

    private function form(array $override = []): array
    {
        return $override + ['name' => 'Priya Nair', 'email' => 'priya@brightfreight.example', 'phone' => '+971 4 555 0188', 'country' => 'ae',
            'company' => 'Bright Freight', 'job_title' => 'Operations Director', 'message' => 'We want a demo and pricing for about 30 users this week.', 'consent' => '1'];
    }

    public function test_a_member_creates_a_lead_by_hand_and_it_goes_through_the_normal_pipeline(): void
    {
        $this->actingAs($this->member)->get('/leads/new')->assertOk()->assertSee('New lead')->assertSee('Temperature');

        $response = $this->actingAs($this->member)->post('/leads', $this->form());
        $lead = Lead::where('email', 'priya@brightfreight.example')->firstOrFail();
        $response->assertRedirect(route('leads.show', $lead));

        $this->assertSame('Manual', $lead->source->name);
        $this->assertTrue($lead->source->isManual());
        $this->assertFalse($lead->source->active, 'the Manual source has no webhook');
        $this->assertSame($this->member->id, $lead->created_by);
        $this->assertSame('AE', $lead->country);
        $this->assertGreaterThan(0, $lead->score);
        $this->assertNotNull($lead->owner_id, 'routed by the normal rules');
        $this->assertNotNull($lead->sla_status);
        $this->assertContains('created_manual', $lead->events->pluck('type')->all());
        $this->assertContains('scored', $lead->events->pluck('type')->all());
    }

    public function test_no_automatic_first_message_goes_out_for_a_manual_lead(): void
    {
        $this->connectWhatsApp();
        config(['routewise.messaging.driver' => 'cloud']);
        $this->actingAs($this->member)->post('/leads', $this->form());

        $lead = Lead::where('email', 'priya@brightfreight.example')->firstOrFail();
        $this->assertSame(0, Message::where('lead_id', $lead->id)->count());
        $this->assertNotContains('autoreply', $lead->events->pluck('type')->all());
    }

    public function test_a_hand_set_temperature_is_separate_from_the_calculated_tier(): void
    {
        $this->actingAs($this->member)->post('/leads', $this->form(['temperature' => 'cold', 'temperature_reason' => 'Wants to wait until Q3']));
        $lead = Lead::where('email', 'priya@brightfreight.example')->firstOrFail();

        $this->assertSame('cold', $lead->temperature);
        $this->assertNotSame('cold', $lead->tier, 'the strong message scored higher; the calculated tier is untouched');
        $this->assertSame($this->member->id, $lead->temperature_set_by);
        $this->assertNotNull($lead->temperature_set_at);
        $this->assertSame('Wants to wait until Q3', $lead->temperature_reason);
        $this->assertSame('cold', $lead->temperatureForDisplay());
        $event = $lead->events->firstWhere('type', 'temperature_set');
        $this->assertStringContainsString('Wants to wait until Q3', $event->message);
        $this->assertSame($lead->tier, $event->meta['calculated_tier']);
    }

    public function test_the_lead_page_shows_who_set_the_temperature_and_why(): void
    {
        $this->actingAs($this->member)->post('/leads', $this->form(['temperature' => 'warm', 'temperature_reason' => 'Met at the trade show']));
        $lead = Lead::where('email', 'priya@brightfreight.example')->firstOrFail();

        $page = $this->actingAs($this->member)->get("/leads/{$lead->uuid}")->assertOk();
        $page->assertSee('Set by '.$this->member->name)->assertSee('Met at the trade show')->assertDontSee('since been removed');
    }

    public function test_a_rescore_never_overwrites_the_hand_set_temperature(): void
    {
        $this->actingAs($this->member)->post('/leads', $this->form(['temperature' => 'cold']));
        $lead = Lead::where('email', 'priya@brightfreight.example')->firstOrFail();

        $this->actingAs($this->member)->post("/leads/{$lead->uuid}/rescore")->assertRedirect();
        $this->assertSame('cold', $lead->refresh()->temperature);
        $this->assertNotNull($lead->temperature_set_at);
    }

    public function test_the_temperature_can_be_changed_and_cleared_with_history(): void
    {
        $this->actingAs($this->member)->post('/leads', $this->form());
        $lead = Lead::where('email', 'priya@brightfreight.example')->firstOrFail();
        $this->assertNull($lead->temperature);
        $this->assertSame($lead->tier, $lead->temperatureForDisplay());

        $this->actingAs($this->member)->post("/leads/{$lead->uuid}/temperature", ['temperature' => 'hot', 'reason' => 'Asked for a call today'])->assertRedirect();
        $this->assertSame('hot', $lead->refresh()->temperature);
        $this->actingAs($this->member)->post("/leads/{$lead->uuid}/temperature", ['temperature' => 'warm'])->assertRedirect();
        $this->assertSame('warm', $lead->refresh()->temperature);
        $this->assertNull($lead->temperature_reason, 'the reason belongs to the setting that gave it');
        $this->actingAs($this->member)->post("/leads/{$lead->uuid}/temperature", ['temperature' => ''])->assertRedirect();
        $lead->refresh();
        $this->assertNull($lead->temperature);
        $this->assertNull($lead->temperature_set_by);

        $this->assertSame(3, $lead->events->where('type', 'temperature_set')->count());
        $this->assertSame(3, \App\Models\AuditLog::where('action', 'lead.temperature_set')->count());
    }

    public function test_an_invalid_temperature_or_missing_contact_detail_is_refused(): void
    {
        $this->actingAs($this->member)->post('/leads', $this->form(['temperature' => 'scorching']))->assertSessionHasErrors('temperature');
        $this->actingAs($this->member)->post('/leads', $this->form(['email' => '', 'phone' => '']))->assertSessionHasErrors(['email', 'phone']);
        $this->actingAs($this->member)->post('/leads', $this->form(['name' => '']))->assertSessionHasErrors('name');
        $this->assertSame(0, Lead::count());

        $lead = Lead::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'A', 'score' => 1, 'tier' => 'cold', 'status' => 'routed', 'received_at' => now()]);
        $this->actingAs($this->member)->post("/leads/{$lead->uuid}/temperature", ['temperature' => 'lukewarm'])->assertSessionHasErrors('temperature');
    }

    public function test_the_same_person_entered_twice_is_linked_not_doubled(): void
    {
        config(['routewise.crm.driver' => 'native']);
        $this->actingAs($this->member)->post('/leads', $this->form())->assertRedirect();
        $this->actingAs($this->member)->post('/leads', $this->form())->assertRedirect();

        $this->assertSame(2, Lead::count());
        $this->assertSame(1, Lead::where('status', Lead::STATUS_DUPLICATE)->count());
        $this->assertSame(1, \App\Models\Contact::where('email', 'priya@brightfreight.example')->count());
    }

    public function test_a_chosen_owner_is_used_and_another_workspaces_owner_is_refused(): void
    {
        $chosen = $this->owner('Lena Park');
        $this->actingAs($this->member)->post('/leads', $this->form(['owner_id' => $chosen->id]))->assertRedirect();
        $this->assertSame($chosen->id, Lead::where('email', 'priya@brightfreight.example')->firstOrFail()->owner_id);

        $foreign = $this->inWorkspace($this->makeWorkspace(), fn () => $this->owner('Foreign Owner'));
        $this->actingAs($this->member)->post('/leads', $this->form(['email' => 'someone@else.example', 'phone' => '+1 415 555 0101', 'owner_id' => $foreign->id]))->assertSessionHasErrors('owner_id');
        $this->assertNull(Lead::where('email', 'someone@else.example')->first());
    }

    public function test_a_viewer_cannot_create_a_lead_or_change_a_temperature(): void
    {
        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->get('/leads/new')->assertForbidden();
        $this->actingAs($viewer)->post('/leads', $this->form())->assertForbidden();
        $this->assertSame(0, Lead::count());

        $this->actingAs($this->member)->post('/leads', $this->form());
        $lead = Lead::firstOrFail();
        $this->actingAs($viewer)->post("/leads/{$lead->uuid}/temperature", ['temperature' => 'hot'])->assertForbidden();
        $this->actingAs($viewer)->get("/leads/{$lead->uuid}")->assertOk()->assertDontSee('Save temperature');
    }

    public function test_manual_leads_count_against_the_monthly_lead_limit(): void
    {
        $this->workspace->forceFill(['plan' => 'trial'])->save();
        config(['plans.plans.trial.limits.leads_per_month' => 1]);

        $this->actingAs($this->member)->post('/leads', $this->form())->assertRedirect();
        $this->actingAs($this->member)->post('/leads', $this->form(['email' => 'second@person.example', 'phone' => '+1 415 555 0102']));
        $this->assertSame(1, Lead::count(), 'the second lead is refused at the plan limit');
    }

    public function test_the_manual_source_is_private_to_its_workspace_and_is_not_an_endpoint(): void
    {
        $this->actingAs($this->member)->post('/leads', $this->form());
        $manual = LeadSource::where('kind', 'manual')->firstOrFail();

        $this->assertSame(1, LeadSource::where('kind', 'manual')->count());
        $this->actingAs($this->member)->post('/leads', $this->form(['email' => 'other@person.example', 'phone' => '+1 415 555 0103']));
        $this->assertSame(1, LeadSource::where('kind', 'manual')->count(), 'one Manual source per workspace');

        // nobody can post to it
        $this->webhook($manual, $this->goodLead(), [], null, 'any')->assertStatus(403);   // inactive: refused before the signature is even read
        $other = $this->inWorkspace($this->makeWorkspace(), fn () => LeadSource::manual());
        $this->assertNotSame($manual->id, $other->id);

        // and it is not listed as an endpoint, nor counted against the sources limit
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/sources')->assertOk()->assertDontSee('manual-');
        $this->assertSame(0, app(\App\Services\Billing\Entitlements::class)->usage('sources'));
    }
}
