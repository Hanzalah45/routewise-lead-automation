<?php

namespace App\Support;

/** A spreadsheet runs a cell that starts with = + - @ as a formula. Prefixing an apostrophe turns it back into text. */
final class CsvSafe
{
    public static function cell(null|string|int|float $value): string
    {
        $cell = (string) $value;

        // A real number (a score of -5) is not a formula; only text that merely starts with one of the characters is neutralised.
        if (is_int($value) || is_float($value)) {
            return $cell;
        }

        return self::risky($cell) ? "'".$cell : $cell;
    }

    /**
     * Text a spreadsheet could run as a formula. A phone number such as +971 4 555 0188 (only digits, spaces, + ( ) . -) holds no function name, so it cannot do anything:
     * leaving it alone keeps exported phone numbers usable and lets an exported file be imported again.
     */
    public static function risky(string $cell): bool
    {
        if ($cell === '' || ! in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return false;
        }

        return ! preg_match('/^[+\-]?[\d\s().\-]*\d[\d\s().\-]*$/', $cell);
    }

    /** @param  array<int,null|string|int|float>  $cells */
    public static function row(array $cells): array
    {
        return array_map([self::class, 'cell'], $cells);
    }
}
