<?php

namespace App\Services\FollowUps;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Support\Say;

/** The customer wrote back: the rest of a planned chase is no longer needed. The reminders stay in the history as cancelled, with the reason. */
class ChaseStopper
{
    /** @return int how many reminders were cancelled */
    public static function onReply(Lead $lead, string $channel): int
    {
        $open = FollowUp::where('lead_id', $lead->id)->where('status', 'open')->where('stops_on_reply', true);
        $n = (int) (clone $open)->count();
        if ($n === 0) {
            return 0;
        }
        $open->update(['status' => 'cancelled', 'completed_at' => now(), 'outcome' => 'They replied on '.$channel.', so the chase was stopped.']);
        $lead->record('chase_stopped', $n === 1
            ? Say::t(':name replied on :channel, so 1 planned chase reminder was cancelled. Answer them now.', ['name' => $lead->fullName(), 'channel' => $channel], ['channel'])
            : Say::t(':name replied on :channel, so :count planned chase reminders were cancelled. Answer them now.', ['name' => $lead->fullName(), 'channel' => $channel, 'count' => $n], ['channel']), ['cancelled' => $n]);

        return $n;
    }
}
