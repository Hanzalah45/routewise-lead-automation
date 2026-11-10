<?php

namespace App\Actions\Crm;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Deletes a contact, company or deal. Related records are kept and simply lose the link (deals stay when their contact goes). */
class DeleteCrmRecord
{
    public function handle(Contact|Company|Deal $record, User $actor): void
    {
        $label = match (true) {
            $record instanceof Contact => 'contact',
            $record instanceof Company => 'company',
            default => 'deal',
        };
        $name = $record instanceof Contact ? $record->fullName() : $record->name;

        // A delete cannot be undone, so a member may only delete what they created or own; managers and above may delete any record they can read.
        $mine = $record->created_by === $actor->id || ($record->owner_id !== null && $record->owner_id === app(\App\Support\RecordVisibility::class)->ownerId($actor));
        if ($actor->rank() < \App\Models\Workspace::ROLE_RANK['manager'] && ! $mine) {
            throw \App\Exceptions\RuleViolation::because('You can delete records you created or own. Ask a manager to delete this one.');
        }

        // Notes and tasks written on a deal belong to the deal: they stay when the contact they also mention is deleted.
        if ($record instanceof Contact) {
            \App\Models\Activity::where('contact_id', $record->id)->whereNotNull('deal_id')->update(['contact_id' => null]);
        }

        $record->delete();
        AuditLog::record("crm.{$label}_deleted", $actor, null, ['name' => $name]);
    }
}
