<?php

namespace App\Services\Retention;

use App\Models\OutboxMessage;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What happens to a workspace after its trial or paid period is over: it stays readable and exportable for 30 days, the owners are
 * warned a week before the end of that time, and then every record of the workspace is deleted (the promise in the privacy policy).
 *
 * Deleting only happens when ROUTEWISE_AUTO_DELETE is on. With it off, `run()` still marks end dates and sends the warning, and reports what it would delete.
 * The demo workspace is never touched. Nothing here keeps personal data: the ledger row holds only the public id, the plan and counts.
 */
class EndedWorkspaces
{
    /** @return array{marked:int,cleared:int,warned:int,deleted:int,would_delete:int} */
    public function run(bool $delete): array
    {
        $out = ['marked' => 0, 'cleared' => 0, 'warned' => 0, 'deleted' => 0, 'would_delete' => 0];
        $days = max(1, (int) config('routewise.retention.delete_after_days', 30));
        $warnDays = max(1, min($days - 1, (int) config('routewise.retention.warn_days_before', 7)));

        foreach (Workspace::where('is_demo', false)->cursor() as $workspace) {
            if (! $workspace->isReadOnly()) {
                if ($workspace->ended_at !== null) {          // paid again, or extended: the clock starts over
                    $workspace->forceFill(['ended_at' => null, 'deletion_warned_at' => null])->save();
                    $out['cleared']++;
                }

                continue;
            }

            if ($workspace->ended_at === null) {
                $workspace->forceFill(['ended_at' => $this->endedOn($workspace)])->save();
                $out['marked']++;
            }

            $deleteOn = $workspace->ended_at->copy()->addDays($days);

            if ($deleteOn->lte(now())) {
                if ($delete) {
                    $this->purge($workspace);
                    $out['deleted']++;
                } else {
                    $out['would_delete']++;
                }

                continue;
            }

            if ($workspace->deletion_warned_at === null && $deleteOn->lte(now()->addDays($warnDays))) {
                $this->warn($workspace, $deleteOn);
                $out['warned']++;
            }
        }

        return $out;
    }

    private function endedOn(Workspace $workspace): \Illuminate\Support\Carbon
    {
        $date = $workspace->trialExpired() ? $workspace->trial_ends_at : DB::table('subscriptions')->where('workspace_id', $workspace->id)->max('current_period_ends_at');

        $date = $date ? \Illuminate\Support\Carbon::parse($date) : now();

        return $date->isFuture() ? now() : $date;
    }

    private function warn(Workspace $workspace, \Illuminate\Support\Carbon $deleteOn): void
    {
        $owners = $workspace->memberships()->whereIn('role', ['owner', 'admin'])->where('status', 'active')->with('user')->get()->pluck('user.email')->filter()->unique();

        app(CurrentWorkspace::class)->runAs($workspace, function () use ($owners, $workspace, $deleteOn) {
            foreach ($owners as $email) {
                OutboxMessage::create(['channel' => 'email', 'kind' => 'retention', 'recipient' => $email, 'created_at' => now(),
                    'subject' => 'Your workspace data will be deleted on '.$deleteOn->format('j F Y'),
                    'body' => "The trial or paid period of \"{$workspace->name}\" has ended. After {$deleteOn->format('j F Y')} we delete all of its data: leads, contacts, deals, messages and settings.\n\n"
                        ."Until then you can still read everything and download it from Settings > Privacy requests. To keep your data, choose a plan under Plan and usage before that date.", ]);
            }
        });

        $workspace->forceFill(['deletion_warned_at' => now()])->save();
    }

    /** Deletes every record that belongs to the workspace, then the workspace and the people who had no other workspace. */
    public function purge(Workspace $workspace): void
    {
        $rows = 0;
        $peopleIds = DB::table('workspace_user')->where('workspace_id', $workspace->id)->pluck('user_id')->all();
        $leadIds = DB::table('leads')->where('workspace_id', $workspace->id)->pluck('id');
        \Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('attachments/'.$workspace->id);   // the files kept on its leads

        DB::transaction(function () use ($workspace, $leadIds, &$rows) {
            // The few tables that hang off a lead and carry no workspace column of their own.
            foreach ($leadIds->chunk(500) as $chunk) {
                foreach (['lead_events', 'crm_sync_attempts', 'lead_tag'] as $table) {
                    if (Schema::hasTable($table)) {
                        $rows += DB::table($table)->whereIn('lead_id', $chunk)->delete();
                    }
                }
            }

            // Tables point at each other, so a table that is still referenced is retried after the others are gone (each try is its own savepoint).
            $pending = array_values(array_filter(Schema::getTableListing(schemaQualified: false),
                fn ($t) => ! in_array($t, ['workspaces', 'workspace_deletions'], true) && Schema::hasColumn($t, 'workspace_id')));
            for ($pass = 0; $pass < 10 && $pending; $pass++) {
                $next = [];
                foreach ($pending as $table) {
                    try {
                        $rows += DB::transaction(fn () => DB::table($table)->where('workspace_id', $workspace->id)->delete());
                    } catch (\Illuminate\Database\QueryException $e) {
                        $next[] = $table;
                    }
                }
                if (count($next) === count($pending)) {
                    throw new \RuntimeException('Could not delete these tables in any order: '.implode(', ', $next));
                }
                $pending = $next;
            }

            DB::table('users')->where('current_workspace_id', $workspace->id)->update(['current_workspace_id' => null]);
            DB::table('workspaces')->where('id', $workspace->id)->delete();
        });

        // A person who belonged only to this workspace has no reason left to keep an account.
        $people = 0;
        foreach ($peopleIds as $userId) {
            if (! DB::table('workspace_user')->where('user_id', $userId)->exists()) {
                DB::table('sessions')->where('user_id', $userId)->delete();
                $people += DB::table('users')->where('id', $userId)->delete();
            }
        }

        DB::table('workspace_deletions')->insert([
            'workspace_uuid' => (string) $workspace->uuid, 'plan' => $workspace->plan, 'ended_at' => $workspace->ended_at,
            'deleted_at' => now(), 'rows_deleted' => $rows, 'people_deleted' => $people,
        ]);
    }
}
