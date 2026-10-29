<?php

namespace App\Support;

/** Amounts are stored as whole minor units (cents) and shown with their currency code, never as floating point. */
final class Money
{
    public static function format(?int $cents, string $currency = 'USD'): string
    {
        return $cents === null ? 'No amount' : $currency.' '.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }

    /** Turns "12,500.50" or "12500" into cents; null for blank. */
    public static function toCents(null|string|int|float $input): ?int
    {
        if ($input === null || trim((string) $input) === '') {
            return null;
        }

        return (int) round(((float) str_replace(',', '', (string) $input)) * 100);
    }
}
