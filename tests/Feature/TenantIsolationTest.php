<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** One customer must never see, change or infer another customer's data. These tests act as a person in workspace B against workspace A's records. */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private Workspace $other;

    private User $bAdmin;

    private Lead $leadA;

    private Owner $ownerA;

    private LeadSource $sourceA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->ownerA = $this->owner('Sam Ortega');
        $this->sourceA = $this->source();
        $this->webhook($this->sourceA, $this->goodLead())->assertCreated();
        $this->leadA = Lead::firstOrFail();

        $this->other = $this->makeWorkspace('Customer B');
        $this->bAdmin = $this->memberOf($this->other, 'admin');
    }

    private function memberOf(Workspace $workspace, string $role): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, $role);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    public function test_without_a_workspace_the_scoped_models_return_nothing(): void
    {
        app(CurrentWorkspace::class)->set(null);

        $this->assertSame(0, Lead::count());
        $this->assertSame(0, Owner::count());
        $this->assertNull(Setting::get('anything'));
    }

    public function test_a_second_workspace_sees_none_of_the_first_ones_records(): void
    {
        $this->inWorkspace($this->other, function () {
            $this->assertSame(0, Lead::count());
            $this->assertSame(0, Owner::count());
            $this->assertSame(0, LeadSource::count());
            $this->assertNull(Lead::where('uuid', $this->leadA->uuid)->first());
        });
        $this->assertSame(1, $this->inWorkspace($this->workspace, fn () => Lead::count()));
    }

    public function test_another_workspaces_lead_answers_404_for_every_action(): void
    {
        $uuid = $this->leadA->uuid;
        $me = $this->actingAs($this->bAdmin);

        $me->get("/leads/{$uuid}")->assertNotFound();
        foreach (['retry', 'assign', 'spam', 'rescore', 'contacted', 'requalify', 'message', 'simulate-reply'] as $action) {
            $this->post("/leads/{$uuid}/{$action}", ['owner_id' => null, 'channel' => 'call', 'body' => 'x'])->assertNotFound();
        }
        $this->assertSame('synced', $this->inWorkspace($this->workspace, fn () => Lead::firstOrFail()->status));
    }

    public function test_the_lead_list_and_its_search_never_include_another_workspace(): void
    {
        $this->actingAs($this->bAdmin)->get('/leads/list')->assertOk()->assertDontSee('Elena Fischer');
        $this->get('/leads/list?q=Elena')->assertOk()->assertDontSee('Elena Fischer');
        $this->get('/leads/list?owner='.$this->ownerA->id)->assertOk()->assertDontSee('Elena Fischer');
    }

    public function test_an_owner_from_another_workspace_cannot_be_assigned_to_a_lead(): void
    {
        $ownerB = $this->inWorkspace($this->other, fn () => Owner::create(['name' => 'B Owner', 'email' => 'b@b.example', 'capacity_per_day' => 5, 'active' => true]));
        $leadB = $this->inWorkspace($this->other, function () {
            $source = new LeadSource(['name' => 'B form', 'slug' => 'b-form', 'active' => true]);
            $source->setSecret('s');
            $source->save();

            return Lead::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'lead_source_id' => $source->id, 'first_name' => 'Bee', 'email' => 'bee@b.example', 'status' => 'synced', 'received_at' => now()]);
        });

        // Assigning workspace A's owner to workspace B's lead fails validation (and never leaks that the id exists).
        $this->actingAs($this->bAdmin)->post("/leads/{$leadB->uuid}/assign", ['owner_id' => $this->ownerA->id])->assertSessionHasErrors('owner_id');
        $this->assertNull($this->inWorkspace($this->other, fn () => $leadB->fresh()->owner_id));
        $this->post("/leads/{$leadB->uuid}/assign", ['owner_id' => $ownerB->id])->assertSessionHasNoErrors();
    }

    public function test_owners_sources_and_settings_of_another_workspace_cannot_be_reached(): void
    {
        $this->actingAs($this->bAdmin);

        $this->put("/owners/{$this->ownerA->id}", ['name' => 'Hacked', 'email' => 'h@h.example', 'capacity_per_day' => 1])->assertNotFound();
        $this->post("/sources/{$this->sourceA->id}/rotate")->assertNotFound();
        $this->post("/sources/{$this->sourceA->id}/toggle")->assertNotFound();
        $this->assertSame('Sam Ortega', $this->inWorkspace($this->workspace, fn () => $this->ownerA->fresh()->name));

        $this->inWorkspace($this->workspace, fn () => Setting::put('secret.flag', 'A-only'));
        $this->assertNull($this->inWorkspace($this->other, fn () => Setting::get('secret.flag')));
    }

    public function test_a_webhook_files_the_lead_under_the_source_owner_workspace_only(): void
    {
        $this->webhook($this->sourceA, $this->goodLead(['email' => 'second@northbeam.example', 'phone' => '+49 30 5550 9999']))->assertCreated();

        $this->assertSame(2, $this->inWorkspace($this->workspace, fn () => Lead::count()));
        $this->assertSame(0, $this->inWorkspace($this->other, fn () => Lead::count()));
    }

    public function test_a_suspended_workspace_refuses_webhooks(): void
    {
        $this->workspace->forceFill(['status' => 'suspended'])->save();

        $this->webhook($this->sourceA, $this->goodLead(['email' => 'late@x.example']))->assertForbidden();
    }

    public function test_the_audit_log_shows_only_this_workspaces_entries(): void
    {
        $this->inWorkspace($this->workspace, fn () => \App\Models\AuditLog::record('member.invited', null, null, ['email' => 'only-in-a@x.example']));

        $this->actingAs($this->bAdmin)->get('/audit-log')->assertOk()->assertDontSee('only-in-a@x.example');
    }
}
