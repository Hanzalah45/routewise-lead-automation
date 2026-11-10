<?php

namespace App\Support;

/**
 * The activity list is history for a person, not a log for an engineer. This turns the system's event sentences into plain ones
 * and drops internal ids. The original event stays in the database and on the classic lead page.
 */
class HumanEvent
{
    /** A CRM error with the web-status numbers taken out: "(503)" and "(422: ...)" mean nothing to a business owner. */
    public static function crmError(?string $message): string
    {
        $m = trim((string) $message);
        $rules = [
            '/CRM server error \(\d+\) while saving the (\w+)\.?/i' => 'Your CRM had a problem while saving the $1. We will try again.',
            '/CRM rate limit reached while saving the (\w+)\.?/i' => 'Your CRM asked us to slow down. We will try again.',
            '/CRM rejected the credentials \(\d+\)\.?/i' => 'Your CRM did not accept the saved login. Reconnect it in Settings.',
            '/CRM answered \d+ without an id for the (\w+)\.?/i' => 'Your CRM replied without confirming it saved the $1.',
            '/CRM rejected the (\w+) \(\d+(?:: (.*?))?\)\.?/i' => 'Your CRM did not accept the $1. $2',
        ];

        return trim((string) preg_replace(array_keys($rules), array_values($rules), $m));
    }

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
