<?php

namespace App\Support;

use App\Models\Lead;
use Carbon\CarbonInterface;

/**
 * The one plain sentence that tells a person what to do about a lead: who is waiting, how long, who owns it, what to do now.
 * Used on Today and on the lead page so the product speaks the same way in both places.
 */
class ActionLine
{
    public static function for(Lead $lead, ?CarbonInterface $due, ?CarbonInterface $now = null): string
    {
        $now ??= now();
        $first = trim((string) $lead->first_name) !== '' ? trim((string) $lead->first_name) : $lead->fullName();
        $owner = $lead->owner?->name;
        $action = $lead->phone ? 'Call' : 'Email';
        $ownership = $owner ? "{$owner} owns this lead." : 'Nobody owns this lead yet.';

        if ($lead->isClosed()) {
            if ($lead->erased_at !== null) {
                return 'This person asked for their data to be erased. Nothing more to do here: it stays in your counts and reply times only.';
            }

            return "{$first} is closed: ".Lead::closeLabel($lead->closed_reason).'. Reopen it if the conversation starts again.';
        }
        if ($lead->first_response_at !== null) {
            // "ago", never "before": a time measured against the moment of reading, not against some other event.
            return "{$first} was answered ".$lead->first_response_at->diffForHumans($now, ['syntax' => CarbonInterface::DIFF_RELATIVE_TO_NOW]).'.';
        }
        if ($due === null) {
            return "{$first} has not been contacted yet. {$ownership} {$action} when you can.";
        }
        $span = $due->diffForHumans($now, ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'join' => ' ']);

        return $due->lt($now)
            ? "{$first} is {$span} overdue. {$ownership} {$action} now."
            : "{$first} should hear back within {$span}. {$ownership} {$action} now.";
    }
}
