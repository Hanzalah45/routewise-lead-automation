<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\RecordVisibility;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Telling a teammate about a lead ("@Mia, can you call this one?"). Only people who can open the lead are told, so a mention can never show a lead to someone
 * who is not allowed to see it.
 */
class Mentions
{
    /** The active members of this workspace except the person writing, by name. @return Collection<int,User> */
    public static function people(User $me): Collection
    {
        $workspace = app(CurrentWorkspace::class)->get();

        return $workspace ? $workspace->users()->where('users.id', '!=', $me->id)->orderBy('users.name')->get(['users.id', 'users.name', 'users.email']) : collect();
    }

    /** Whether this person could open the lead themselves, by the same rules the lists use. */
    public static function canOpen(Lead $lead, User $person): bool
    {
        $visibility = app(RecordVisibility::class);
        $before = Auth::user();
        try {
            Auth::setUser($person);
            $visibility->flush();   // the rules are remembered per person; start clean for this one

            return Lead::query()->visible()->whereKey($lead->id)->exists();
        } finally {
            $before ? Auth::setUser($before) : Auth::forgetUser();
            $visibility->flush();
        }
    }
}
