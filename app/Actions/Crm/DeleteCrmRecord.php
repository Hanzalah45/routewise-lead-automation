<?php

namespace App\Actions\Crm;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\TrashItem;
use App\Models\User;
use App\Services\Crm\Trash;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a contact, company or deal. Related records are kept and simply lose the link (deals stay when their contact goes).
 * The record is copied to the 30-day trash first, in the same transaction, so a mistake can be undone.
 */
class DeleteCrmRecord
{
    public function handle(Contact|Company|Deal $record, User $actor): TrashItem
    {
        $label = match (true) {
            $record instanceof Contact => 'contact',
            $record instanceof Company => 'company',
            default => 'deal',
        };
        $name = $record instanceof Contact ? $record->fullName() : $record->name;

        // A member may only delete what they created or own; managers and above may delete any record they can read.
        if (! app(\App\Support\RecordVisibility::class)->canDelete($record, $actor)) {
            throw \App\Exceptions\RuleViolation::because(__('You can delete records you created or own. Ask a manager to delete this one.'));
        }

        return DB::transaction(function () use ($record, $actor, $label, $name) {
            $item = app(Trash::class)->put($record, $actor);

            // Notes and tasks written on a deal belong to the deal: they stay when the contact they also mention is deleted.
            if ($record instanceof Contact) {
                \App\Models\Activity::where('contact_id', $record->id)->whereNotNull('deal_id')->update(['contact_id' => null]);
            }

            DB::table('taggables')->where('taggable_type', $record::class)->where('taggable_id', $record->id)->delete();   // the trash copy remembers the tags
            $record->delete();
            AuditLog::record("crm.{$label}_deleted", $actor, null, ['name' => $name]);

            return $item;
        });
    }
}
