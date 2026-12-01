<?php

namespace App\Support;

/** The sentences that the browser's JavaScript builds itself (resources/js/shell.js, function t()). The page writes them, in the person's language, into window.hzT. */
class JsStrings
{
    public const KEYS = [
        'Reply was due :time',
        'Reply is due :time',
        'Reply is overdue by',
        'Time left to reply',
        'Not assigned',
        'Open this lead',
        ':action now',
        'Call',
        'Email',
        'Open',
        'Signing in…',
        'Hide filters',
        'Filters',
        'Type at least 2 letters.',
        'Searching…',
        'More than 20 match. Type more to narrow them.',
        'Nothing matches ":q".',
        ':n results',
        'No results',
        'Could not search. Try again.',
        'Could not search',
        'Working…',
        'Copied',
        'Press Ctrl+C',
        'Copy',
        'Spam is never routed to anyone.',
        'Goes to the :segment segment. :reason',
        'Choose people',
        'Are you sure?',
        'Move this deal to ":name"? This closes the deal.',
        'overdue',
        'left, due soon',
        'left to reply'
];

    /** @return array<string,string> only the sentences whose translation differs from the English, so English pages send nothing */
    public static function forPage(): array
    {
        $out = [];
        foreach (self::KEYS as $key) {
            $text = __($key);
            if ($text !== $key) {
                $out[$key] = $text;
            }
        }

        return $out;
    }
}
