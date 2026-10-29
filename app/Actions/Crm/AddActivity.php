<?php

namespace App\Actions\Crm;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\User;

class AddActivity
{
    /** @param  array{kind:string,body:string,due_at?:?string}  $data */
    public function handle(Contact|Deal $subject, ?User $actor, array $data): Activity
    {
        return Activity::create([
            'contact_id' => $subject instanceof Contact ? $subject->id : $subject->contact_id,
            'deal_id' => $subject instanceof Deal ? $subject->id : null,
            'user_id' => $actor?->id,
            'kind' => $data['kind'],
            'body' => trim($data['body']),
            'due_at' => $data['kind'] === 'task' ? ($data['due_at'] ?? null) : null,
        ]);
    }
}
