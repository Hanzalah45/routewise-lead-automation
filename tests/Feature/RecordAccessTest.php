<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\Owner;
use App\Models\Setting;
use App\Models\User;
use App\Services\Onboarding\WorkspaceFactory;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Who may read which leads, enforced on the server for every read path, whatever the interface hides. */
class RecordAccessTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $ana;     // member, linked to owner Ana
    private User $ben;     // member, linked to owner Ben
    private Owner $ownerAna;
    private Owner $ownerBen;
    private Lead $leadAna;
    private Lead $leadBen;
    private Lead $leadNobody;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();

        $this->ana = User::factory()->agent()->create(['name' => 'Ana Agent']);
        $this->ben = User::factory()->agent()->create(['name' => 'Ben Agent']);
        $this->ownerAna = $this->owner('Ana Agent');
        $this->ownerBen = $this->owner('Ben Agent');
        $this->ownerAna->update(['user_id' => $this->ana->id]);
        $this->ownerBen->update(['user_id' => $this->ben->id]);

        $this->leadAna = $this->lead('Alpine', 'Anaslead', $this->ownerAna);
        $this->leadBen = $this->lead('Zebulon', 'Benslead', $this->ownerBen, 'dead');
        $this->leadNobody = $this->lead('Quentin', 'Unowned', null);

        $this->scope('own');
    }

    private function lead(string $first, string $last, ?Owner $owner, string $status = 'routed'): Lead
    {
        return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => $first, 'last_name' => $last,
            'email' => strtolower($last).'@example.test', 'score' => 50, 'tier' => 'warm', 'status' => $status, 'owner_id' => $owner?->id, 'received_at' => now()]);
    }

    private function scope(string $value): void
    {
        Setting::put(RecordVisibility::SCOPE_KEY, $value);
        app(RecordVisibility::class)->flush();
    }

    // ------------------------------------------------------------------ what a scoped member can read

    public function test_a_member_sees_only_the_leads_assigned_to_them(): void
    {
        $this->actingAs($this->ana)->get('/leads/list')->assertOk()->assertSee('Anaslead')->assertDontSee('Benslead')->assertDontSee('Unowned');
        $this->actingAs($this->ben)->get('/leads/list')->assertOk()->assertSee('Benslead')->assertDontSee('Anaslead');
    }

    public function test_changing_the_url_or_the_request_cannot_reach_someone_elses_lead(): void
    {
        $uuid = $this->leadBen->uuid;
        $this->actingAs($this->ana)->get("/leads/{$uuid}")->assertNotFound();
        foreach (['retry', 'assign', 'spam', 'rescore', 'contacted', 'requalify', 'message', 'temperature'] as $action) {
            $this->actingAs($this->ana)->post("/leads/{$uuid}/{$action}", ['owner_id' => $this->ownerAna->id, 'temperature' => 'hot', 'body' => 'hi', 'channel' => 'call'])->assertNotFound();
        }
        $this->leadBen->refresh();
        $this->assertSame($this->ownerBen->id, $this->leadBen->owner_id);
        $this->assertNull($this->leadBen->temperature);
        $this->assertSame('dead', $this->leadBen->status);
    }

    public function test_the_list_filters_search_and_counts_cannot_widen_what_a_member_sees(): void
    {
        $this->actingAs($this->ana)->get('/leads/list?owner='.$this->ownerBen->id)->assertOk()->assertDontSee('Zebulon');
        $this->actingAs($this->ana)->get('/leads/list?q=Benslead')->assertOk()->assertDontSee('Zebulon');
        $this->actingAs($this->ana)->get('/leads/list?status=dead')->assertOk()->assertDontSee('Zebulon');
        $this->actingAs($this->ana)->get('/leads/list?owner=none')->assertOk()->assertDontSee('Quentin');
        $this->actingAs($this->ana)->get('/leads/list?q='.$this->leadBen->uuid)->assertOk()->assertDontSee('Zebulon');
    }

    public function test_no_authenticated_page_shows_another_members_lead(): void
    {
        OutboxMessage::create(['lead_id' => $this->leadBen->id, 'channel' => 'email', 'recipient' => 'x@example.test', 'subject' => 'About Zebulon Benslead', 'body' => 'private']);

        // the same walk proves the test can see the lead at all: a manager's dashboard and outbox do show it
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->get('/dashboard')->assertSee('Zebulon');
        $this->actingAs($manager)->get('/outbox')->assertSee('Zebulon');

        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! in_array('auth', $route->gatherMiddleware(), true) || str_contains($route->uri(), '{')) {
                continue;
            }
            $response = $this->actingAs($this->ana)->get('/'.$route->uri());
            if ($response->getStatusCode() === 200) {
                $this->assertStringNotContainsString('Zebulon', $response->getContent(), "/{$route->uri()} shows another member's lead");
                $this->assertStringNotContainsString('Benslead', $response->getContent(), "/{$route->uri()} shows another member's lead");
            }
            $checked++;
        }
        $this->assertGreaterThan(10, $checked);
    }

    public function test_the_lead_logs_that_quote_messages_are_closed_to_a_scoped_member(): void
    {
        $this->actingAs($this->ana)->get('/outbox')->assertForbidden();
        $this->actingAs($this->ana)->get('/deliveries')->assertForbidden();
        $this->actingAs($this->ana)->get('/leads/list')->assertDontSee('href="'.route('outbox.index').'"', false);
    }

    public function test_dashboard_numbers_for_a_member_count_only_their_leads(): void
    {
        $this->actingAs($this->ana);
        $mine = app(\App\Services\DashboardMetrics::class)->build();
        $this->actingAs(User::factory()->manager()->create());
        $all = app(\App\Services\DashboardMetrics::class)->build();

        $this->assertSame(1, $mine['kpis']['received_today']);
        $this->assertSame(3, $all['kpis']['received_today']);
    }

    // ------------------------------------------------------------------ who still sees everything

    public function test_managers_admins_owners_and_viewers_read_every_lead(): void
    {
        foreach (['manager', 'admin', 'owner', 'viewer'] as $role) {
            $user = User::factory()->{$role}()->create();
            $this->actingAs($user)->get('/leads/list')->assertOk()->assertSee('Anaslead')->assertSee('Benslead')->assertSee('Unowned');
            $this->actingAs($user)->get("/leads/{$this->leadBen->uuid}")->assertOk();
        }
    }

    public function test_the_all_setting_and_a_workspace_that_never_saved_it_keep_the_old_behaviour(): void
    {
        $this->scope('all');
        $this->actingAs($this->ana)->get('/leads/list')->assertSee('Anaslead')->assertSee('Benslead');

        Setting::put(RecordVisibility::SCOPE_KEY, '');
        app(RecordVisibility::class)->flush();
        $this->actingAs($this->ana)->get('/leads/list')->assertSee('Benslead');
    }

    public function test_a_member_without_an_owner_profile_sees_only_what_they_entered(): void
    {
        $carl = User::factory()->agent()->create(['name' => 'Carl Unlinked']);
        $this->actingAs($carl)->get('/leads/list')->assertOk()->assertDontSee('Anaslead')->assertDontSee('Benslead')->assertSee('not linked to a lead owner profile');

        $this->actingAs($carl)->post('/leads', ['name' => 'Mine Entered', 'email' => 'mine@entered.example', 'owner_id' => $this->ownerBen->id])->assertRedirect();
        $mine = Lead::where('email', 'mine@entered.example')->firstOrFail();
        $this->actingAs($carl)->get('/leads/list')->assertSee('Entered');
        $this->actingAs($carl)->get("/leads/{$mine->uuid}")->assertOk();
    }

    // ------------------------------------------------------------------ reassigning

    public function test_a_member_may_reassign_only_when_the_workspace_allows_it(): void
    {
        $this->actingAs($this->ana)->post("/leads/{$this->leadAna->uuid}/assign", ['owner_id' => $this->ownerBen->id, 'reason' => 'Ben has the region'])->assertRedirect();
        $this->assertSame($this->ownerBen->id, $this->leadAna->refresh()->owner_id);

        Setting::put(RecordVisibility::REASSIGN_KEY, '0');
        $this->actingAs($this->ben)->post("/leads/{$this->leadBen->uuid}/assign", ['owner_id' => $this->ownerAna->id])->assertForbidden();
        $this->assertSame($this->ownerBen->id, $this->leadBen->refresh()->owner_id);

        $manager = User::factory()->manager()->create();
        $this->actingAs($manager)->post("/leads/{$this->leadBen->uuid}/assign", ['owner_id' => $this->ownerAna->id])->assertRedirect();
        $this->assertSame($this->ownerAna->id, $this->leadBen->refresh()->owner_id);
    }

    public function test_a_reassignment_keeps_who_what_why_and_the_lead_history(): void
    {
        $manager = User::factory()->manager()->create(['name' => 'Mia Manager']);
        $before = $this->leadAna->events()->count();
        $this->actingAs($manager)->post("/leads/{$this->leadAna->uuid}/assign", ['owner_id' => $this->ownerBen->id, 'reason' => 'Ana is on leave'])->assertRedirect();

        $event = $this->leadAna->events()->where('type', 'reassigned')->firstOrFail();
        $this->assertStringContainsString('from Ana Agent to Ben Agent by Mia Manager', $event->message);
        $this->assertStringContainsString('Ana is on leave', $event->message);
        $this->assertSame([$this->ownerAna->id, $this->ownerBen->id, $manager->id], [$event->meta['from_owner_id'], $event->meta['to_owner_id'], $event->meta['by']]);
        $this->assertGreaterThan($before, $this->leadAna->events()->count(), 'earlier history is kept');
        $this->assertSame(1, AuditLog::where('action', 'lead.reassigned')->count());
        $this->assertSame('ben.agent@routewise.test', OutboxMessage::where('lead_id', $this->leadAna->id)->latest('id')->value('recipient'));

        // the lead is now Ben's and no longer Ana's
        $this->actingAs($this->ana)->get("/leads/{$this->leadAna->uuid}")->assertNotFound();
        $this->actingAs($this->ben)->get("/leads/{$this->leadAna->uuid}")->assertOk();
    }

    // ------------------------------------------------------------------ linking logins, settings, tenants

    public function test_owner_links_are_admin_only_and_only_to_members_of_this_workspace(): void
    {
        $admin = User::factory()->admin()->create();
        $stranger = $this->inWorkspace($this->makeWorkspace(), fn () => User::factory()->agent()->create());
        $newcomer = User::factory()->agent()->create();
        $payload = ['name' => 'Dee Newcomer', 'email' => 'dee@routewise.test', 'capacity_per_day' => 10];

        $this->actingAs($this->ana)->post('/owners', $payload + ['user_id' => $newcomer->id])->assertForbidden();
        $this->actingAs($admin)->post('/owners', $payload + ['user_id' => $stranger->id])->assertSessionHasErrors('user_id');
        $this->actingAs($admin)->post('/owners', ['email' => 'dup@routewise.test'] + $payload + ['user_id' => $this->ana->id])->assertSessionHasErrors('user_id');
        $this->actingAs($admin)->post('/owners', $payload + ['user_id' => $newcomer->id])->assertRedirect();
        $this->assertSame($newcomer->id, Owner::where('email', 'dee@routewise.test')->value('user_id'));
    }

    public function test_access_settings_are_admin_only_validated_and_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($this->ana)->put('/workspace/access', ['member_scope' => 'all'])->assertForbidden();
        $this->actingAs($admin)->put('/workspace/access', ['member_scope' => 'everything'])->assertSessionHasErrors('member_scope');

        $this->actingAs($admin)->put('/workspace/access', ['member_scope' => 'all', 'member_reassign' => '0'])->assertRedirect();
        $this->assertSame('all', app(RecordVisibility::class)->memberScope());
        $this->assertFalse(app(RecordVisibility::class)->memberMayReassign());
        $entry = AuditLog::where('action', 'workspace.access_updated')->latest('id')->firstOrFail();
        $this->assertSame('own', $entry->meta['before']['member_scope']);

        $this->actingAs($admin)->get('/workspace')->assertOk()->assertSee('Who sees which leads');
    }

    public function test_a_new_workspace_starts_with_members_seeing_only_their_own_leads(): void
    {
        $founder = User::factory()->create();
        $workspace = app(WorkspaceFactory::class)->create($founder, ['name' => 'Fresh Co', 'country' => 'US', 'timezone' => 'UTC']);

        $this->inWorkspace($workspace, function () {
            $this->assertSame('own', app(RecordVisibility::class)->memberScope());
            $this->assertFalse(app(RecordVisibility::class)->memberMayReassign());
        });
    }

    public function test_another_workspaces_member_sees_nothing_of_this_one(): void
    {
        $other = $this->makeWorkspace('Other customer');
        $outsider = $this->inWorkspace($other, fn () => User::factory()->agent()->create());
        $this->actingAs($outsider)->get("/leads/{$this->leadAna->uuid}")->assertNotFound();
        $this->actingAs($outsider)->get('/leads/list')->assertOk()->assertDontSee('Anaslead');
    }
}
