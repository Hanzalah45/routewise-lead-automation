<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The privacy policy promises: 30 days after a workspace ends, its data is deleted. This is that promise, with a warning first and a switch that is off until the owner turns it on. */
class WorkspaceRetentionTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function endedWorkspace(string $name, int $endedDaysAgo): array
    {
        $ws = $this->makeWorkspace($name, 'expired');
        $ws->forceFill(['ended_at' => now()->subDays($endedDaysAgo)])->save();
        $owner = User::factory()->create(['email' => Str::slug($name).'@x.example', 'current_workspace_id' => $ws->id]);
        $ws->addMember($owner, 'owner');
        $lead = $this->inWorkspace($ws, function () {
            $src = $this->source('site-'.Str::random(4));

            return Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $src->id, 'first_name' => 'Zed', 'email' => 'zed@x.example', 'consent' => true, 'score' => 10, 'tier' => 'cold',
                'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending']);
        });
        DB::table('lead_events')->insert(['lead_id' => $lead->id, 'type' => 'created', 'message' => 'Lead created', 'created_at' => now()]);

        return [$ws, $owner, $lead];
    }

    public function test_nothing_is_deleted_while_the_switch_is_off(): void
    {
        config(['routewise.retention.auto_delete' => false]);
        [$ws] = $this->endedWorkspace('Old Co', 40);

        $this->artisan('workspaces:delete-ended')->expectsOutputToContain('would delete 1')->assertSuccessful();

        $this->assertDatabaseHas('workspaces', ['id' => $ws->id]);
        $this->assertSame(1, DB::table('leads')->where('workspace_id', $ws->id)->count());
    }

    public function test_an_ended_workspace_is_deleted_after_thirty_days_with_its_people(): void
    {
        config(['routewise.retention.auto_delete' => true]);
        [$ws, $owner, $lead] = $this->endedWorkspace('Gone Co', 31);
        [$other, , $otherLead] = $this->endedWorkspace('Recent Co', 5);

        $this->artisan('workspaces:delete-ended')->assertSuccessful();

        $this->assertDatabaseMissing('workspaces', ['id' => $ws->id]);
        $this->assertDatabaseMissing('leads', ['id' => $lead->id]);
        $this->assertSame(0, DB::table('lead_events')->where('lead_id', $lead->id)->count());
        $this->assertDatabaseMissing('users', ['id' => $owner->id]);
        // another customer, still inside the 30 days, is untouched
        $this->assertDatabaseHas('workspaces', ['id' => $other->id]);
        $this->assertDatabaseHas('leads', ['id' => $otherLead->id]);
        $this->assertSame(1, DB::table('lead_events')->where('lead_id', $otherLead->id)->count());
        // the ledger holds no personal data
        $row = DB::table('workspace_deletions')->where('workspace_uuid', $ws->uuid)->first();
        $this->assertNotNull($row);
        $this->assertGreaterThan(0, $row->rows_deleted);
        $this->assertStringNotContainsString('x.example', json_encode($row));
    }

    public function test_a_person_who_also_belongs_to_another_workspace_keeps_their_account(): void
    {
        config(['routewise.retention.auto_delete' => true]);
        [$ws, $owner] = $this->endedWorkspace('Shared Gone', 35);
        $keep = $this->makeWorkspace('Keeps going', 'internal');
        $keep->addMember($owner, 'admin');

        $this->artisan('workspaces:delete-ended')->assertSuccessful();

        $this->assertDatabaseMissing('workspaces', ['id' => $ws->id]);
        $this->assertDatabaseHas('users', ['id' => $owner->id]);
        $this->assertNull(User::find($owner->id)->current_workspace_id);
    }

    public function test_owners_are_warned_a_week_before_once(): void
    {
        config(['routewise.retention.auto_delete' => true]);
        [$ws] = $this->endedWorkspace('Warn Co', 25);

        $this->artisan('workspaces:delete-ended')->assertSuccessful();
        $this->artisan('workspaces:delete-ended')->assertSuccessful();

        $mails = app(CurrentWorkspace::class)->runAs($ws, fn () => OutboxMessage::where('kind', 'retention')->get());
        $this->assertCount(1, $mails);
        $this->assertStringContainsString('will be deleted', $mails->first()->subject);
        $this->assertDatabaseHas('workspaces', ['id' => $ws->id]);
    }

    public function test_a_workspace_that_pays_again_starts_over_and_the_demo_is_never_touched(): void
    {
        config(['routewise.retention.auto_delete' => true]);
        [$paid] = $this->endedWorkspace('Back Co', 33);
        $paid->forceFill(['plan' => 'internal'])->save();           // active plan: not read-only any more
        [$demo] = $this->endedWorkspace('Demo Co', 60);
        $demo->forceFill(['is_demo' => true])->save();

        $this->artisan('workspaces:delete-ended')->assertSuccessful();

        $this->assertDatabaseHas('workspaces', ['id' => $paid->id, 'ended_at' => null]);
        $this->assertDatabaseHas('workspaces', ['id' => $demo->id]);
    }

    public function test_the_end_date_is_taken_from_the_trial_when_the_job_first_sees_it(): void
    {
        config(['routewise.retention.auto_delete' => true]);
        $ws = $this->makeWorkspace('Trial Co', 'trial');
        $ws->forceFill(['trial_ends_at' => now()->subDays(10)])->save();

        $this->artisan('workspaces:delete-ended')->assertSuccessful();

        $ws->refresh();
        $this->assertNotNull($ws->ended_at);
        $this->assertTrue($ws->ended_at->isSameDay(now()->subDays(10)));
        $this->assertDatabaseHas('workspaces', ['id' => $ws->id]);
    }
}
