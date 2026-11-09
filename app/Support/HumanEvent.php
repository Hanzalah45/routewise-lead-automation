<?php

namespace App\Support;

/**
 * The activity list is history for a person, not a log for an engineer. This turns the system's event sentences into plain ones
 * and drops internal ids. The original event stays in the database and on the classic lead page.
 */
class HumanEvent
{
    public static function text(string $message): string
    {
        $m = trim($message);

        $rules = [
            '/^Still no first contact after the second deadline.*$/i' => 'Still nobody has contacted them. The manager was alerted again.',
            '/^CRM contact owner updated.*$/i' => 'The owner was updated in your CRM.',
            '/^Reassigned from (.+?) to (.+?)(?: \(.*)?$/i' => 'Moved from $1 to $2.',
            '/^Saved to the CRM.*$/i' => 'Saved to your CRM.',
            '/^Another submission arrived from the same person.*$/i' => 'They wrote again.',
            '/^(.+?): covers .+, handles .+, no leads yet today\.?$/i' => 'Routed to $1, who covers this region and customer type.',
            '/^Scored \d+ \(hot\)\.?$/i' => 'Rated high priority.',
            '/^Scored \d+ \(warm\)\.?$/i' => 'Rated medium priority.',
            '/^Scored \d+ \(cold\)\.?$/i' => 'Rated low priority.',
        ];
        foreach ($rules as $pattern => $replacement) {
            if (preg_match($pattern, $m)) {
                return preg_replace($pattern, $replacement, $m);
            }
        }

        // Any internal id such as ct_abc123 or dl_xyz in brackets is noise for a person.
        return trim(preg_replace('/\s*\((?:[^)]*\b(?:ct|dl)_[a-z0-9]+[^)]*)\)/i', '', $m));
    }
}
