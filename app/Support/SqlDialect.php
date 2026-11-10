<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** The few places SQLite (development, tests) and MySQL (production) spell the same thing differently. */
class SqlDialect
{
    /** Seconds from one timestamp column to another (negative when the second is earlier). */
    public static function seconds(string $from, string $to): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "(strftime('%s', {$to}) - strftime('%s', {$from}))"
            : "TIMESTAMPDIFF(SECOND, {$from}, {$to})";
    }

    /** The calendar day of a timestamp column, as 'YYYY-MM-DD'. */
    public static function day(string $column, int $offsetSeconds = 0): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return $offsetSeconds === 0 ? "strftime('%Y-%m-%d', {$column})" : sprintf("strftime('%%Y-%%m-%%d', {$column}, '%+d seconds')", $offsetSeconds);
        }

        return $offsetSeconds === 0 ? "DATE_FORMAT({$column}, '%Y-%m-%d')" : "DATE_FORMAT(DATE_ADD({$column}, INTERVAL {$offsetSeconds} SECOND), '%Y-%m-%d')";
    }

    /** A text value inside a JSON column, unquoted. */
    public static function jsonText(string $column, string $key): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "json_extract({$column}, '\$.{$key}')"
            : "JSON_UNQUOTE(JSON_EXTRACT({$column}, '\$.{$key}'))";
    }

    /** Counts the rows that match a condition inside one grouped or plain aggregate query. */
    public static function countIf(string $condition): string
    {
        return "COALESCE(SUM(CASE WHEN {$condition} THEN 1 ELSE 0 END), 0)";
    }
}
