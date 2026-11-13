<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\SavedReply;
use App\Models\User;
use App\Services\Engage\EngageSettings;

/** Fills the fields in a saved reply ({first_name}, {name}, {my_name}, {business}) for one lead and one sender. Anything else in braces is left as written. */
class SavedReplyFiller
{
    /** @return array{subject:?string, body:string} */
    public function fill(SavedReply $reply, Lead $lead, User $sender): array
    {
        $first = trim((string) $lead->first_name) ?: 'there';
        $values = [
            '{first_name}' => $first,
            '{name}' => trim($lead->fullName()) ?: $first,
            '{my_name}' => explode(' ', trim($sender->name))[0] ?: $sender->name,
            '{business}' => app(EngageSettings::class)->brand(),
        ];

        return [
            'subject' => $reply->subject !== null ? strtr($reply->subject, $values) : null,
            'body' => strtr($reply->body, $values),
        ];
    }

    /** Names in braces that are not one of the known fields. @return list<string> */
    public static function unknownFields(string ...$texts): array
    {
        $bad = [];
        foreach ($texts as $text) {
            preg_match_all('/\{([^{}]*)\}/u', $text, $m);
            foreach ($m[1] as $name) {
                if (! array_key_exists($name, SavedReply::FIELDS)) {
                    $bad[] = '{'.$name.'}';
                }
            }
        }

        return array_values(array_unique($bad));
    }
}
