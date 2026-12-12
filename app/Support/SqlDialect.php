<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** The few places SQLite (development, tests), MySQL and PostgreSQL (production) spell the same thing differently. */
class SqlDialect
{
    /** Seconds from one timestamp column to another (negative when the second is earlier). */
    public static function seconds(string $from, string $to): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "(strftime('%s', {$to}) - strftime('%s', {$from}))",
            'pgsql' => "EXTRACT(EPOCH FROM ({$to}::timestamp - {$from}::timestamp))",
            default => "TIMESTAMPDIFF(SECOND, {$from}, {$to})",
        };
    }

    /** The calendar day of a timestamp column, as 'YYYY-MM-DD'. */
    public static function day(string $column, int $offsetSeconds = 0): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            return $offsetSeconds === 0 ? "TO_CHAR({$column}, 'YYYY-MM-DD')" : sprintf("TO_CHAR({$column} + INTERVAL '%d seconds', 'YYYY-MM-DD')", $offsetSeconds);
        }
        if (DB::connection()->getDriverName() === 'sqlite') {
            return $offsetSeconds === 0 ? "strftime('%Y-%m-%d', {$column})" : sprintf("strftime('%%Y-%%m-%%d', {$column}, '%+d seconds')", $offsetSeconds);
        }

        return $offsetSeconds === 0 ? "DATE_FORMAT({$column}, '%Y-%m-%d')" : "DATE_FORMAT(DATE_ADD({$column}, INTERVAL {$offsetSeconds} SECOND), '%Y-%m-%d')";
    }

    /** A text value inside a JSON column, unquoted. */
    public static function jsonText(string $column, string $key): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "json_extract({$column}, '\$.{$key}')",
            'pgsql' => "({$column}::jsonb ->> '".str_replace('"', '', $key)."')",
            default => "JSON_UNQUOTE(JSON_EXTRACT({$column}, '\$.{$key}'))",
        };
    }

    /** Counts the rows that match a condition inside one grouped or plain aggregate query. */
    public static function countIf(string $condition): string
    {
        return "COALESCE(SUM(CASE WHEN {$condition} THEN 1 ELSE 0 END), 0)";
    }

    /** The literal for boolean true in raw SQL: PostgreSQL does not compare a boolean column with the number 1. */
    public static function true(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'TRUE' : '1';
    }

    /** An expression or placeholder read as a number (text from a JSON field must be cast on PostgreSQL; the others convert it on their own). */
    public static function number(string $expr): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? "CAST({$expr} AS numeric)" : "({$expr} + 0)";
    }

    public static function isPgsql(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }
}
