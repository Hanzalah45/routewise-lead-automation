<?php

namespace Tests\Feature;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Invitation;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/**
 * A guard for tables nobody has written yet: every table that carries a workspace_id must sit behind the workspace scope, so a new feature
 * (phone numbers, recordings, connectors) cannot ship readable across customers by forgetting one trait. A table that is deliberately not
 * behind the scope must be named here with the reason, and the reason is checked by a person in review. The few that are reached by an id
 * from a URL (invitations, memberships, the workspace switch) have their own cross-customer tests below.
 */
class TenantCoverageTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    /** @var array<string,string> table => why it is not behind the global scope */
    private const NOT_SCOPED = [
        'api_tokens' => 'A request has no workspace until its token is found; every list and revoke names the workspace (SuperAdminTest tries another workspace\'s token and gets 404).',
        'audit_logs' => 'AuditLog has its own workspace scope (rows without a workspace are visible to nobody); covered by TenantIsolationTest.',
        'billing_events' => 'Platform-level billing log written by the operator or the payment webhook; no route takes its id and the portal never lists it.',
        'subscriptions' => 'Platform-level paid period of a workspace; read through the workspace and never bound from a URL.',
        'invitations' => 'Reached only through $workspace->invitations() in the team actions; the revoke route is tested below.',
        'workspace_user' => 'Memberships are reached only through $workspace->memberships() or the user; the role and remove routes are tested below.',
    ];

    /** @return array<string,class-string> */
    private function modelsByTable(): array
    {
        $map = [];
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (class_exists($class) && is_subclass_of($class, \Illuminate\Database\Eloquent\Model::class)) {
                $map[(new $class)->getTable()] = $class;
            }
        }

        return $map;
    }

    private function memberOf(Workspace $workspace, string $role): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, $role);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    public function test_every_table_with_a_workspace_id_is_behind_the_workspace_scope(): void
    {
        $models = $this->modelsByTable();
        $problems = [];
        foreach (Schema::getTables() as $table) {
            $name = $table['name'];
            if (! Schema::hasColumn($name, 'workspace_id') || array_key_exists($name, self::NOT_SCOPED)) {
                continue;
            }
            if (! isset($models[$name])) {
                $problems[] = "{$name} has a workspace_id but no model";
            } elseif (! in_array(BelongsToWorkspace::class, class_uses_recursive($models[$name]), true)) {
                $problems[] = "{$name} ({$models[$name]}) is not behind the workspace scope";
            }
        }

        $this->assertSame([], $problems, "Tables that could be read across customers:\n".implode("\n", $problems));
    }

    public function test_the_exceptions_list_only_names_tables_that_still_exist_and_give_a_reason(): void
    {
        foreach (self::NOT_SCOPED as $table => $reason) {
            $this->assertTrue(Schema::hasColumn($table, 'workspace_id'), "{$table} no longer has a workspace_id: remove it from the list");
            $this->assertGreaterThan(40, strlen($reason), "{$table} needs a real reason");
        }
    }

    public function test_every_scoped_model_fails_closed_without_a_workspace_and_filters_by_the_current_one(): void
    {
        $scoped = array_filter($this->modelsByTable(), fn ($class) => in_array(BelongsToWorkspace::class, class_uses_recursive($class), true));
        $this->assertNotEmpty($scoped);
        $workspace = $this->makeWorkspace('Coverage');

        foreach ($scoped as $table => $class) {
            app(CurrentWorkspace::class)->set(null);
            $this->assertStringContainsString('1 = 0', $class::query()->toRawSql(), "{$class} must return nothing when no workspace is selected");

            app(CurrentWorkspace::class)->runAs($workspace->id, function () use ($class, $table, $workspace) {
                $this->assertMatchesRegularExpression('/"?'.preg_quote($table, '/').'"?\."?workspace_id"? = '.$workspace->id.'/', $class::query()->toRawSql(), "{$class} must filter by the current workspace");
            });
        }
    }

    public function test_another_customers_admin_cannot_revoke_change_or_remove_what_belongs_to_this_workspace(): void
    {
        $inviteA = Invitation::forceCreate(['workspace_id' => $this->workspace->id, 'email' => 'new@a.example', 'role' => 'member', 'token_hash' => hash('sha256', 'tok-a'), 'expires_at' => now()->addDays(7)]);
        $memberA = $this->memberOf($this->workspace, 'member');
        $membershipA = $this->workspace->memberships()->where('user_id', $memberA->id)->firstOrFail();
        $bAdmin = $this->memberOf($this->makeWorkspace('Customer B'), 'admin');

        $this->actingAs($bAdmin)->delete(route('invitations.revoke', $inviteA->id))->assertNotFound();
        $this->actingAs($bAdmin)->put(route('members.role', $membershipA->id), ['role' => 'admin'])->assertNotFound();
        $this->actingAs($bAdmin)->delete(route('members.remove', $membershipA->id))->assertNotFound();

        $this->assertNull($inviteA->fresh()->revoked_at);
        $this->assertSame('member', $membershipA->fresh()->role);
        $this->assertSame('active', $membershipA->fresh()->status);
    }

    public function test_a_person_cannot_switch_into_a_workspace_they_do_not_belong_to(): void
    {
        $bAdmin = $this->memberOf($this->makeWorkspace('Customer B'), 'admin');
        $before = $bAdmin->current_workspace_id;

        $this->actingAs($bAdmin)->post(route('workspaces.switch', $this->workspace->uuid))->assertStatus(404);

        $this->assertSame($before, $bAdmin->fresh()->current_workspace_id);
    }
}
