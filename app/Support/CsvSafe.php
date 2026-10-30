<?php

namespace App\Support;

/** A spreadsheet runs a cell that starts with = + - @ as a formula. Prefixing an apostrophe turns it back into text. */
final class CsvSafe
{
    public static function cell(null|string|int|float $value): string
    {
        $cell = (string) $value;

        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$cell : $cell;
    }

    /** @param  array<int,null|string|int|float>  $cells */
    public static function row(array $cells): array
    {
        return array_map([self::class, 'cell'], $cells);
    }
}
