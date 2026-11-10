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

        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }

    /** @param  array<int,null|string|int|float>  $cells */
    public static function row(array $cells): array
    {
        return array_map([self::class, 'cell'], $cells);
    }
}
