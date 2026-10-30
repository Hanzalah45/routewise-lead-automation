<?php

namespace App\Services\Calls;

/** Turns a WebVTT transcript into plain "[mm:ss] text" lines a person can read. Text without timestamps is kept as it is. Never keeps markup. */
class TranscriptParser
{
    public static function plain(string $raw): string
    {
        $raw = str_replace(["\r\n", "\r"], "\n", trim($raw));
        if (! str_contains($raw, '-->')) {
            return trim(strip_tags($raw));
        }

        $lines = [];
        $at = null;
        foreach (explode("\n", $raw) as $line) {
            $line = trim($line);
            if ($line === '' || $line === 'WEBVTT' || str_starts_with($line, 'NOTE') || ctype_digit($line)) {
                continue;
            }
            if (preg_match('/^(?:(\d+):)?(\d{1,2}):(\d{2})(?:[.,]\d+)?\s*-->/', $line, $m)) {
                $at = sprintf('%02d:%02d', (int) $m[1] * 60 + (int) $m[2], (int) $m[3]);

                continue;
            }
            $text = trim(strip_tags($line));
            if ($text !== '') {
                $lines[] = '['.($at ?? '00:00').'] '.$text;
            }
        }

        return implode("\n", $lines);
    }
}
