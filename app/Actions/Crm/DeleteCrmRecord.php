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

        $record->delete();
        AuditLog::record("crm.{$label}_deleted", $actor, null, ['name' => $name]);
    }
}
