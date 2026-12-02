<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The platform operator's area: who may enter, what it shows (never customers' records), and what it can do. */
class SuperAdminTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $boss;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boss = User::factory()->create(['name' => 'Platform Boss', 'email' => 'boss@corehives.test']);
        $this->boss->forceFill(['is_platform_admin' => true])->save();
        $this->customer = User::factory()->withRole('owner')->create(['name' => 'Olive Owner', 'email' => 'olive@acme.test']);
        $email = 'secret.person@client.test';
        Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Secretina', 'email' => $email, 'email_normalized' => $email, 'message' => 'Very private message', 'status' => 'synced', 'received_at' => now()]);
    }

    public function test_only_a_super_admin_gets_in_and_the_flag_cannot_be_mass_assigned(): void
    {
        $this->get('/superadmin')->assertRedirect('/login');
        $this->actingAs($this->customer)->get('/superadmin')->assertNotFound();
        $this->actingAs($this->customer)->get('/superadmin/workspaces')->assertNotFound();
        $this->actingAs($this->boss)->get('/superadmin')->assertOk()->assertSee('Overview');

        $user = new User(['name' => 'X', 'email' => 'x@x.test', 'password' => 'secret12345', 'is_platform_admin' => true]);
        $this->assertFalse((bool) $user->is_platform_admin);
    }

    public function test_two_factor_can_be_required(): void
    {
        config(['routewise.superadmin_requires_2fa' => true]);
        $this->actingAs($this->boss)->get('/superadmin')->assertRedirect(route('security.show'));
    }

    public function test_it_lists_companies_and_admins_but_never_their_leads(): void
    {
        foreach (['/superadmin', '/superadmin/workspaces', '/superadmin/workspaces/'.$this->workspace->uuid, '/superadmin/admins'] as $page) {
            $this->actingAs($this->boss)->get($page)->assertOk()->assertSee('Test workspace')
                ->assertDontSee('Secretina')->assertDontSee('secret.person@client.test')->assertDontSee('Very private message');
        }
        $this->actingAs($this->boss)->get('/superadmin/workspaces/'.$this->workspace->uuid)->assertSee('olive@acme.test');
        $this->actingAs($this->boss)->get('/superadmin/workspaces?q=olive@acme')->assertSee('Test workspace');
        $this->actingAs($this->boss)->get('/superadmin/workspaces?q=nobody-at-all')->assertSee('No company matches');
    }

    public function test_suspending_keeps_data_tells_the_member_and_is_recorded(): void
    {
        $url = '/superadmin/workspaces/'.$this->workspace->uuid;
        $this->actingAs($this->boss)->post($url.'/suspend', [])->assertSessionHasErrors('reason');
        $this->actingAs($this->boss)->post($url.'/suspend', ['reason' => 'Unpaid invoice'])->assertSessionHas('status');
        $this->assertSame('suspended', $this->workspace->fresh()->status);
        $this->actingAs($this->customer)->get('/today')->assertForbidden()->assertSee('suspended');
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('leads')->count());
        $log = AuditLog::withoutGlobalScope('workspace')->where('action', 'platform.workspace_suspended')->firstOrFail();
        $this->assertSame([$this->workspace->id, $this->boss->id, 'Unpaid invoice'], [$log->workspace_id, $log->user_id, $log->meta['reason']]);

        $this->actingAs($this->boss)->post($url.'/activate')->assertSessionHas('status');
        $this->actingAs($this->customer->fresh())->get('/today')->assertOk();
    }

    public function test_a_plan_can_be_given(): void
    {
        $this->actingAs($this->boss)->post('/superadmin/workspaces/'.$this->workspace->uuid.'/plan', ['plan' => 'growth', 'days' => 30])->assertSessionHas('status');
        $this->assertSame('growth', $this->workspace->fresh()->plan);
        $this->actingAs($this->boss)->post('/superadmin/workspaces/'.$this->workspace->uuid.'/plan', ['plan' => 'internal', 'days' => 30])->assertSessionHasErrors('plan');
    }

    public function test_the_admin_api_needs_a_super_admin_token_and_shows_no_records(): void
    {
        $call = function (string $method, string $path, string $token, array $body = []) {
            app('auth')->forgetGuards();

            return $this->json($method, '/api/v1/admin/'.$path, $body, ['Authorization' => 'Bearer '.$token]);
        };
        $workspaceToken = ApiToken::issue($this->customer, $this->workspace, 'w', true)[1];
        $call('GET', 'overview', $workspaceToken)->assertStatus(403);

        $token = ApiToken::issue($this->boss, null, 'p', true)[1];
        $call('GET', 'overview', $token)->assertOk()->assertJsonPath('data.leads_total', 1);
        $list = $call('GET', 'workspaces', $token)->assertOk()->assertJsonPath('data.0.admins.0.email', 'olive@acme.test');
        $show = $call('GET', 'workspaces/'.$this->workspace->uuid, $token)->assertOk();
        foreach ([$list, $show, $call('GET', 'admins', $token)->assertOk()] as $r) {
            $this->assertStringNotContainsString('Secretina', $r->getContent());
            $this->assertStringNotContainsString('secret.person', $r->getContent());
        }
        $call('POST', 'workspaces/'.$this->workspace->uuid.'/suspend', $token, ['reason' => 'Test'])->assertOk()->assertJsonPath('data.status', 'suspended');
        $call('POST', 'workspaces/'.$this->workspace->uuid.'/activate', $token)->assertOk()->assertJsonPath('data.status', 'active');

        // Once the person stops being a super admin the token stops working.
        $this->artisan('routewise:superadmin', ['email' => 'boss@corehives.test', '--revoke' => true])->assertExitCode(0);
        $call('GET', 'overview', $token)->assertStatus(401);
    }

    public function test_the_command_is_how_a_super_admin_is_made(): void
    {
        $this->artisan('routewise:superadmin', ['email' => 'OLIVE@acme.test'])->assertExitCode(0);
        $this->assertTrue($this->customer->fresh()->is_platform_admin);
        $this->artisan('routewise:superadmin', ['email' => 'nobody@x.test'])->assertExitCode(1);
    }

    public function test_workspace_admins_make_and_revoke_their_own_tokens(): void
    {
        $viewer = User::factory()->viewer()->create();
        $this->actingAs($viewer)->get('/settings/api-tokens')->assertForbidden();
        $page = $this->actingAs($this->customer)->post('/settings/api-tokens', ['name' => 'Zapier', 'access' => 'read', 'days' => 90]);
        $plain = $page->assertSessionHas('new_token')->getSession()->get('new_token');
        $this->assertStringStartsWith('hz_', $plain);
        $row = ApiToken::where('name', 'Zapier')->firstOrFail();
        $this->assertSame([$this->workspace->id, false, hash('sha256', $plain)], [$row->workspace_id, $row->can_write, $row->token_hash]);
        $this->actingAs($this->customer)->get('/settings/api-tokens')->assertOk()->assertSee('Zapier')->assertDontSee($row->token_hash);

        $theirs = ApiToken::issue($this->boss, $this->makeWorkspace(), 'theirs', true)[0];
        $this->actingAs($this->customer)->delete('/settings/api-tokens/'.$theirs->id)->assertNotFound();
        $this->actingAs($this->customer)->delete('/settings/api-tokens/'.$row->id)->assertSessionHas('status');
        $this->assertNotNull($row->fresh()->revoked_at);
    }
}
