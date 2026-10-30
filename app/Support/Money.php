<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Amounts are stored as whole minor units (cents) and shown with their currency code. Parsing and formatting use integers and
 * strings only, so no figure is ever rounded by floating point. A missing amount reads "Not set" and is never treated as zero.
 */
final class Money
{
    public const NOT_SET = 'Not set';

    public static function format(?int $cents, string $currency = 'USD'): string
    {
        if ($cents === null) {
            return self::NOT_SET;
        }

        $whole = intdiv($cents, 100);
        $minor = $cents % 100;

        return $currency.' '.number_format($whole).($minor === 0 ? '' : '.'.str_pad((string) $minor, 2, '0', STR_PAD_LEFT));
    }

    /**
     * Turns "12,500.50" or "12500" into cents; null for blank. Anything else (more than two decimals, letters, a minus sign) is
     * refused rather than guessed at: forms validate first, so this only guards other callers.
     */
    public static function toCents(null|string|int|float $input): ?int
    {
        if ($input === null || trim((string) $input) === '') {
            return null;
        }

        $text = is_float($input) ? number_format($input, 2, '.', '') : str_replace(',', '', trim((string) $input));
        if (! preg_match('/^(\d{1,15})(?:\.(\d{1,2}))?$/', $text, $m)) {
            throw new InvalidArgumentException("Not a valid amount: {$input}");
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }
}
