<?php

namespace App\Services\Calls;

use App\Support\CallSettings;

/**
 * Plain text checks on a transcript. They are hints for a reviewer, never verdicts: "recording mentioned" only says the word appears, not that
 * consent was asked or given; "price mentioned" only says a money amount appears. Watch words are the workspace's own list, matched as whole words.
 */
class TranscriptFlags
{
    /** @return array{recording_mentioned:bool, price_mentioned:bool, watch_words:list<string>} */
    public static function detect(string $text): array
    {
        $lower = mb_strtolower($text);
        $watch = [];
        foreach (CallSettings::watchWords() as $word) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote(mb_strtolower($word), '/').'(?![\p{L}\p{N}])/u', $lower)) {
                $watch[] = $word;
            }
        }

        return [
            'recording_mentioned' => (bool) preg_match('/\b(record|recorded|recording)\b/', $lower),
            'price_mentioned' => (bool) preg_match('/[$€£₹]\s?\d|\b\d[\d,.]*\s?(usd|eur|gbp|pkr|inr|dollars|rupees)\b/i', $text),
            'watch_words' => $watch,
        ];
    }
}
