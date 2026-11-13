<?php

namespace App\Actions\Leads;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Merges a later enquiry from the same person (a lead that intake linked as a duplicate) into the earlier lead, so there is one lead and one history.
 *
 * Nothing is lost: the duplicate's history, messages, follow-ups, meetings, calls, alerts and tags move to the earlier lead; blanks on the earlier lead are filled
 * from the duplicate (never overwritten); and what the person wrote the second time is kept as a note on the earlier lead. The earlier lead keeps its owner, its
 * reply clock and its score. Only then is the empty duplicate row removed. All of it happens in one transaction.
 */
class MergeDuplicate
{
    /** Columns copied onto the earlier lead only where it has nothing. */
    private const FILL = ['phone', 'phone_e164', 'company', 'company_domain', 'job_title', 'country'];
    /** Tables whose rows move to the earlier lead. */
    private const MOVE = ['lead_events', 'messages', 'follow_ups', 'meetings', 'call_records', 'outbox_messages', 'call_intents'];

    /** @throws RuleViolation when the lead is not a duplicate that can be merged */
    public function handle(Lead $duplicate, User $actor): Lead
    {
        if ($duplicate->status !== Lead::STATUS_DUPLICATE || ! $duplicate->duplicate_of_id) {
            throw RuleViolation::because('This lead is not a linked duplicate, so there is nothing to merge.');
        }
        $original = Lead::visible()->find($duplicate->duplicate_of_id);
        if (! $original || $original->id === $duplicate->id) {
            throw RuleViolation::because('The earlier lead this one was linked to is not available to you, so it cannot be merged.');
        }
        if ($original->status === Lead::STATUS_DUPLICATE || $original->status === Lead::STATUS_SPAM) {
            throw RuleViolation::because('The earlier lead is itself a duplicate or marked as spam. Merge it first, or mark this one as spam instead.');
        }
        if ($original->erased_at !== null || $duplicate->erased_at !== null) {
            throw RuleViolation::because('Personal data was erased for this person, so these leads cannot be merged.');
        }

        return DB::transaction(function () use ($duplicate, $original, $actor) {
            $moved = [];
            foreach (self::MOVE as $table) {
                $moved[$table] = DB::table($table)->where('lead_id', $duplicate->id)->update(['lead_id' => $original->id]);
            }

            $fill = [];
            foreach (self::FILL as $col) {
                if (blank($original->{$col}) && filled($duplicate->{$col})) {
                    $fill[$col] = $duplicate->{$col};
                }
            }
            if ($original->consent === null && $duplicate->consent !== null) {
                $fill['consent'] = $duplicate->consent;
            }
            if (blank($original->attribution) && filled($duplicate->attribution)) {
                $fill['attribution'] = $duplicate->attribution;
            }
            $theirs = $duplicate->custom ?? [];
            $mine = $original->custom ?? [];
            $combined = $mine + array_diff_key($theirs, $mine);   // their values only where we have none
            if ($combined !== $mine) {
                $fill['custom'] = $combined;
            }
            if ($fill !== []) {
                $original->forceFill($fill)->save();
            }

            // What they wrote the second time is kept, not discarded.
            $when = app(\App\Support\WorkspaceTime::class)->show($duplicate->received_at, 'j M Y, H:i') ?? 'earlier';
            if (filled($duplicate->message)) {
                $original->record('note', "Second enquiry, received {$when}: ".trim((string) $duplicate->message), ['by' => $actor->name, 'merged_from' => $duplicate->id]);
            }

            DB::table('lead_tag')->where('lead_id', $duplicate->id)->get()->each(fn ($r) => DB::table('lead_tag')->insertOrIgnore(['lead_id' => $original->id, 'tag_id' => $r->tag_id]));

            $original->record('merged', "{$actor->name} merged a duplicate enquiry received {$when} into this lead ({$moved['lead_events']} history lines, {$moved['messages']} messages, {$moved['follow_ups']} follow-ups, {$moved['meetings']} meetings and {$moved['call_records']} calls moved).");
            AuditLog::record('lead.merged', $actor, $original, ['duplicate_id' => $duplicate->id, 'moved' => $moved]);

            DB::table('lead_tag')->where('lead_id', $duplicate->id)->delete();
            $duplicate->delete();

            return $original->refresh();
        });
    }
}
