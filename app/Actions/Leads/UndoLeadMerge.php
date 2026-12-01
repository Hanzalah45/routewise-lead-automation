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
 * Puts a merged lead back: the removed lead returns under its old id with its own fields, and what moved to the lead that stayed goes home again.
 * Only what the merge itself did is reversed. Things people did on the lead that stayed after the merge (new notes, new messages) stay with it.
 * Allowed for 30 days, once, while the lead that stayed still exists.
 */
class UndoLeadMerge
{
    /** @throws RuleViolation when the merge cannot be undone */
    public function handle(LeadMerge $merge, User $actor): Lead
    {
        if ($merge->undone_at !== null) {
            throw RuleViolation::because(__('This merge was already undone.'));
        }
        if (! $merge->isOpen()) {
            throw RuleViolation::because(__('A merge can be undone for :days days. This one is older.', ['days' => LeadMerge::DAYS]));
        }
        $survivor = Lead::visible()->find($merge->survivor_id);
        if (! $survivor) {
            throw RuleViolation::because(__('The lead that stayed is no longer available, so this merge cannot be undone.'));
        }
        if ($survivor->erased_at !== null) {
            throw RuleViolation::because(__('Personal data was erased for this person, so this merge cannot be undone.'));
        }
        $d = $merge->data();
        $row = $d['source_row'] ?? null;
        if (! is_array($row) || ! isset($row['id'])) {
            throw RuleViolation::because(__('The saved copy of this merge is damaged, so it cannot be undone.'));
        }
        if (DB::table('leads')->where('id', $row['id'])->exists()) {
            throw RuleViolation::because(__('A lead with this number exists again, so the merge cannot be undone.'));
        }

        return DB::transaction(function () use ($merge, $survivor, $actor, $d, $row) {
            // Links to things that have gone since are dropped, never invented.
            if (! empty($row['owner_id']) && ! DB::table('owners')->where('id', $row['owner_id'])->exists()) {
                $row['owner_id'] = null;
            }
            if (! empty($row['created_by']) && ! DB::table('users')->where('id', $row['created_by'])->exists()) {
                $row['created_by'] = null;
            }
            if (! empty($row['duplicate_of_id']) && ! DB::table('leads')->where('id', $row['duplicate_of_id'])->exists()) {
                $row['duplicate_of_id'] = null;
            }
            if (! DB::table('lead_sources')->where('id', $row['lead_source_id'])->exists()) {
                throw RuleViolation::because(__('The source this lead came from was deleted, so the merge cannot be undone.'));
            }
            if (! empty($row['external_id']) && DB::table('leads')->where('lead_source_id', $row['lead_source_id'])->where('external_id', $row['external_id'])->exists()) {
                throw RuleViolation::because(__('The same enquiry was received again since, so the merge cannot be undone.'));
            }

            DB::table('leads')->insert($row);
            $back = (int) $row['id'];

            // What moved goes home. Only rows that are still on the lead that stayed.
            foreach ($d['moved'] ?? [] as $table => $ids) {
                if ($ids) {
                    DB::table($table)->whereIn('id', $ids)->where('lead_id', $survivor->id)->update(['lead_id' => $back]);
                }
            }
            foreach ($d['copied'] ?? [] as $table => $rows) {
                foreach ($rows as $r) {
                    DB::table($table)->insertOrIgnore($r);
                }
            }
            foreach ($d['relinked'] ?? [] as $table => $ids) {
                if ($ids) {
                    DB::table($table)->whereIn('id', $ids)->whereNull('lead_id')->update(['lead_id' => $back]);
                }
            }
            if (! empty($d['repointed'])) {
                DB::table('leads')->whereIn('id', $d['repointed'])->where('duplicate_of_id', $survivor->id)->update(['duplicate_of_id' => $back]);
            }

            // Fields the merge filled go back to what they were, unless somebody has changed them since.
            $revert = [];
            foreach ($d['filled'] ?? [] as $col => $before) {
                $current = DB::table('leads')->where('id', $survivor->id)->value($col);
                if ((string) $current === (string) ($d['filled_to'][$col] ?? null)) {
                    $revert[$col] = $before;
                }
            }
            if ($revert) {
                DB::table('leads')->where('id', $survivor->id)->update($revert);
            }

            // Tags.
            if (! empty($d['tags_added'])) {
                DB::table('lead_tag')->where('lead_id', $survivor->id)->whereIn('tag_id', $d['tags_added'])->delete();
            }
            foreach (DB::table('tags')->whereIn('id', $d['tag_ids'] ?? [])->pluck('id') as $tagId) {
                DB::table('lead_tag')->insertOrIgnore(['lead_id' => $back, 'tag_id' => $tagId]);
            }

            // The note and the "merged" line the merge wrote come off the lead that stayed.
            if (! empty($d['events_created'])) {
                DB::table('lead_events')->whereIn('id', $d['events_created'])->where('lead_id', $survivor->id)->delete();
            }

            $merge->update(['undone_at' => now(), 'undone_by' => $actor->name]);
            $restored = Lead::findOrFail($back);
            $restored->record('merge_undone', Say::t(':name undid the merge: this lead is a separate lead again.', ['name' => $actor->name]), ['merge_id' => $merge->id]);
            $survivor->record('merge_undone', Say::t(':name undid the merge of :lead into this lead. They are two leads again.', ['name' => $actor->name, 'lead' => $restored->fullName()]), ['merge_id' => $merge->id]);
            AuditLog::record('lead.merge_undone', $actor, $survivor, ['restored_lead_id' => $back, 'how' => $merge->how]);

            return $restored;
        });
    }
}
