<?php

namespace App\Actions\Leads;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadMerge;
use App\Models\User;
use App\Support\Say;
use Illuminate\Support\Facades\DB;

/**
 * Merges one lead ("the other lead") into another ("this lead", the one that stays), so there is one lead and one history.
 * Used for a duplicate that intake linked (how = duplicate) and for two ordinary leads a person picks (how = manual).
 *
 * Nothing is lost: history, messages, follow-ups, meetings, calls, alerts and tags move to the lead that stays; blanks on it are filled from the other
 * lead (never overwritten); what the other lead wrote is kept as a note. The lead that stays keeps its owner, its reply clock and its score.
 * Then the other lead's row is removed. A copy of that row and a list of what moved is saved in lead_merges, so UndoLeadMerge can put it all back
 * within 30 days. Everything happens in one transaction.
 */
class MergeLeads
{
    /** Columns copied onto the lead that stays only where it has nothing. */
    private const FILL = ['phone', 'phone_e164', 'company', 'company_domain', 'job_title', 'country'];
    /** Tables whose rows move to the lead that stays. */
    public const MOVE = ['lead_events', 'messages', 'follow_ups', 'meetings', 'call_records', 'outbox_messages', 'call_intents', 'lead_attachments'];
    /** Tables whose rows are deleted with the lead by the database; they are copied so an undo can bring them back. */
    public const COPY = ['crm_sync_attempts', 'connector_deliveries'];
    /** Tables whose rows only lose their link when the lead goes; an undo gives the link back. */
    public const RELINK = ['webhook_deliveries', 'unmatched_messages'];

    /** @throws RuleViolation when these two leads cannot be merged */
    public function handle(Lead $other, Lead $into, User $actor, string $how = 'manual'): Lead
    {
        $this->check($other, $into);

        return DB::transaction(function () use ($other, $into, $actor, $how) {
            $undo = ['source_name' => $other->fullName(), 'source_row' => (array) DB::table('leads')->where('id', $other->id)->first(), 'moved' => [], 'copied' => [], 'relinked' => []];

            foreach (self::MOVE as $table) {
                $ids = DB::table($table)->where('lead_id', $other->id)->pluck('id')->all();
                $undo['moved'][$table] = $ids;
                if ($ids) {
                    DB::table($table)->whereIn('id', $ids)->update(['lead_id' => $into->id]);
                }
            }
            foreach (self::COPY as $table) {
                $undo['copied'][$table] = DB::table($table)->where('lead_id', $other->id)->get()->map(fn ($r) => (array) $r)->all();
            }
            foreach (self::RELINK as $table) {
                $undo['relinked'][$table] = DB::table($table)->where('lead_id', $other->id)->pluck('id')->all();
            }

            // Leads that were linked to the other lead as duplicates now point at the lead that stays.
            $undo['repointed'] = DB::table('leads')->where('duplicate_of_id', $other->id)->where('id', '!=', $into->id)->pluck('id')->all();
            if ($undo['repointed']) {
                DB::table('leads')->whereIn('id', $undo['repointed'])->update(['duplicate_of_id' => $into->id]);
            }

            // Blanks are filled, nothing is overwritten. What was there before is kept for the undo.
            $fill = [];
            foreach (self::FILL as $col) {
                if (blank($into->{$col}) && filled($other->{$col})) {
                    $fill[$col] = $other->{$col};
                }
            }
            if ($into->consent === null && $other->consent !== null) {
                $fill['consent'] = $other->consent;
            }
            if (blank($into->attribution) && filled($other->attribution)) {
                $fill['attribution'] = $other->attribution;
            }
            $theirs = $other->custom ?? [];
            $mine = $into->custom ?? [];
            $combined = $mine + array_diff_key($theirs, $mine);   // their values only where we have none
            if ($combined !== $mine) {
                $fill['custom'] = $combined;
            }
            $undo['filled'] = [];
            if ($fill !== []) {
                $raw = (array) DB::table('leads')->where('id', $into->id)->first();
                foreach (array_keys($fill) as $col) {
                    $undo['filled'][$col] = $raw[$col] ?? null;   // the stored value before the merge
                }
                $into->forceFill($fill)->save();
                $after = (array) DB::table('leads')->where('id', $into->id)->first();
                $undo['filled_to'] = array_intersect_key($after, $fill);   // the stored value the merge wrote
            }

            // What they wrote is kept, not discarded.
            $when = app(\App\Support\WorkspaceTime::class)->show($other->received_at, 'j M Y, H:i') ?? 'earlier';
            $created = [];
            if (filled($other->message)) {
                $said = trim((string) $other->message);
                $label = $how === 'duplicate'
                    ? Say::t('Second enquiry, received :when: :message', ['when' => $when, 'message' => $said])
                    : Say::t('From the merged lead :lead, received :when: :message', ['lead' => $other->fullName(), 'when' => $when, 'message' => $said]);
                $created[] = $into->record('note', $label, ['by' => $actor->name, 'merged_from' => $other->id])->id;
            }

            // Tags: the other lead's tags join, and the ones that are new to this lead are remembered.
            $undo['tag_ids'] = DB::table('lead_tag')->where('lead_id', $other->id)->pluck('tag_id')->all();
            $undo['tags_added'] = [];
            foreach ($undo['tag_ids'] as $tagId) {
                if (! DB::table('lead_tag')->where('lead_id', $into->id)->where('tag_id', $tagId)->exists()) {
                    DB::table('lead_tag')->insert(['lead_id' => $into->id, 'tag_id' => $tagId]);
                    $undo['tags_added'][] = $tagId;
                }
            }

            $moved = array_map('count', $undo['moved']);
            $n = fn (int $count, string $one, string $many) => $count.' '.($count === 1 ? $one : $many);
            $counts = $n($moved['lead_events'], 'history line', 'history lines').', '.$n($moved['messages'], 'message', 'messages').', '.$n($moved['follow_ups'], 'follow-up', 'follow-ups').', '
                .$n($moved['meetings'], 'meeting', 'meetings').' and '.$n($moved['call_records'], 'call', 'calls');
            $text = $how === 'duplicate'
                ? "{$actor->name} merged a duplicate enquiry received {$when} into this lead ({$counts} moved)."
                : "{$actor->name} merged the lead {$other->fullName()} (received {$when}) into this lead ({$counts} moved).";
            $mergedEvent = $into->record('merged', $text);
            $created[] = $mergedEvent->id;
            $undo['events_created'] = $created;

            $merge = LeadMerge::create([
                'survivor_id' => $into->id, 'merged_lead_id' => $other->id, 'how' => $how, 'merged_by' => $actor->name,
                'email_normalized' => $other->email_normalized, 'phone_e164' => $other->phone_e164,
                'payload' => json_encode($undo, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            ]);
            $mergedEvent->update(['meta' => ['merge_id' => $merge->id]]);
            AuditLog::record('lead.merged', $actor, $into, ['duplicate_id' => $other->id, 'merged_lead_id' => $other->id, 'how' => $how, 'moved' => $moved]);

            DB::table('lead_tag')->where('lead_id', $other->id)->delete();
            $other->delete();

            return $into->refresh();
        });
    }

    /** @throws RuleViolation */
    private function check(Lead $other, Lead $into): void
    {
        if ($other->id === $into->id) {
            throw RuleViolation::because(__('A lead cannot be merged into itself. Pick a different lead.'));
        }
        if (! Lead::visible()->whereKey($other->id)->exists() || ! Lead::visible()->whereKey($into->id)->exists()) {
            throw RuleViolation::because(__('You can only merge leads you are allowed to open.'));
        }
        if ($other->erased_at !== null || $into->erased_at !== null) {
            throw RuleViolation::because(__('Personal data was erased for this person, so these leads cannot be merged.'));
        }
        if (in_array($into->status, [Lead::STATUS_DUPLICATE, Lead::STATUS_SPAM], true)) {
            throw RuleViolation::because(__('The lead that stays is itself a duplicate or marked as spam. Merge into the earlier lead instead, or mark this one as spam.'));
        }
    }
}
