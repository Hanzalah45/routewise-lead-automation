<?php

namespace App\Support;

use App\Models\Setting;

/**
 * What a workspace can tune about calls: whether a missed incoming call creates a callback follow-up (and after how many minutes), the scorecard
 * rubric, and words to flag in transcripts. Stored per workspace as settings, so one customer's rubric never reaches another.
 */
class CallSettings
{
    public const DEFAULT_RUBRIC = [
        ['key' => 'opening', 'label' => 'Greeted the lead and said who was calling', 'weight' => 15],
        ['key' => 'needs', 'label' => 'Asked about what the lead needs', 'weight' => 30],
        ['key' => 'listening', 'label' => 'Listened and did not interrupt', 'weight' => 20],
        ['key' => 'next_step', 'label' => 'Agreed a clear next step', 'weight' => 25],
        ['key' => 'tone', 'label' => 'Polite and clear', 'weight' => 10],
    ];
    public const MAX_CRITERIA = 10;
    public const MAX_WATCH_WORDS = 20;

    public static function autoCallback(): bool
    {
        return Setting::get('calls.auto_callback') === '1';
    }

    /** Whether the Zoom Phone dialer is shown inside Routewise. Off until an admin has set Zoom up for it (see the Calls page). */
    public static function embeddedDialer(): bool
    {
        return Setting::get('calls.embedded_dialer') === '1';
    }

    public static function callbackMinutes(): int
    {
        return max(5, min(1440, (int) (Setting::get('calls.callback_minutes') ?: 30)));
    }

    /** @return list<array{key:string,label:string,weight:int}> */
    public static function rubric(): array
    {
        $stored = json_decode((string) Setting::get('calls.rubric'), true);

        return is_array($stored) && $stored !== [] ? $stored : self::DEFAULT_RUBRIC;
    }

    /** @return list<string> */
    public static function watchWords(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) Setting::get('calls.watch_words')))));
    }

    /** One criterion per line, "text | weight". Weights are whole numbers from 1 to 100. Returns the problem, or null when saved. */
    public static function saveRubric(string $text, bool $checkOnly = false): ?string
    {
        $criteria = [];
        foreach (preg_split('/\R/', trim($text)) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            [$label, $weight] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '10');
            if ($label === '' || mb_strlen($label) > 120 || ! ctype_digit($weight) || (int) $weight < 1 || (int) $weight > 100) {
                return 'Line '.($i + 1).' needs a short description and a weight from 1 to 100, like: Asked about what the lead needs | 30';
            }
            $criteria[] = ['key' => 'c'.(count($criteria) + 1), 'label' => $label, 'weight' => (int) $weight];
        }
        if ($criteria === [] || count($criteria) > self::MAX_CRITERIA) {
            return 'Give between 1 and '.self::MAX_CRITERIA.' criteria, one per line.';
        }
        if (! $checkOnly) {
            Setting::put('calls.rubric', json_encode($criteria));
        }

        return null;
    }

    public static function save(bool $autoCallback, int $minutes, string $watchWords, bool $embeddedDialer = false): ?string
    {
        $words = array_values(array_unique(array_filter(array_map(fn ($w) => mb_strtolower(trim($w)), explode(',', $watchWords)))));
        if (count($words) > self::MAX_WATCH_WORDS || collect($words)->contains(fn ($w) => mb_strlen($w) > 40)) {
            return 'Use at most '.self::MAX_WATCH_WORDS.' words or short phrases, each up to 40 characters, separated by commas.';
        }
        Setting::put('calls.embedded_dialer', $embeddedDialer ? '1' : '0');
        Setting::put('calls.auto_callback', $autoCallback ? '1' : '0');
        Setting::put('calls.callback_minutes', (string) max(5, min(1440, $minutes)));
        Setting::put('calls.watch_words', implode(', ', $words));

        return null;
    }
}
