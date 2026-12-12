<?php

namespace App\Support;

/**
 * "Contains" search that treats % and _ in what the person typed as plain characters, on SQLite and MySQL alike.
 * The escape character is "!" because a backslash means different things to the two databases.
 */
final class Like
{
    public static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_substr($term, 0, 100)).'%';
    }

    /**
     * Adds "any of these columns contains the term" to a query as one bracketed condition.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     * @param  list<string>  $columns  fixed column names, never user input
     */
    public static function any($query, array $columns, string $term, bool $or = false)
    {
        // Every word typed must appear somewhere (so "Ana Smith" finds first name Ana, last name Smith); each word may be in any of the columns.
        $words = array_slice(preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5);
        $group = function ($all) use ($columns, $words) {
            foreach ($words as $word) {
                $pattern = self::pattern($word);
                $all->where(function ($w) use ($columns, $pattern) {
                    foreach ($columns as $column) {
                        $w->orWhereRaw("lower({$column}) like ? escape '!'", [mb_strtolower($pattern)]);   // PostgreSQL's LIKE is case-sensitive, so both sides are lowered
                    }
                });
            }
        };

        return $or ? $query->orWhere($group) : $query->where($group);
    }
}
