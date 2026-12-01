<?php

namespace App\Support;

/** The languages the product offers (config/locales.php) and which one a request should use. */
class Locales
{
    /** @return array<string,array{name:string,dir:string,carbon:string}> */
    public static function all(): array
    {
        return (array) config('locales.supported', []);
    }

    public static function isSupported(mixed $code): bool
    {
        return is_string($code) && array_key_exists($code, self::all());
    }

    public static function direction(?string $code = null): string
    {
        return self::all()[$code ?? app()->getLocale()]['dir'] ?? 'ltr';
    }

    /** The first language in an Accept-Language header that we offer ("de-CH,de;q=0.9,en;q=0.5" gives "de"), or null. */
    public static function fromHeader(?string $header): ?string
    {
        if (! $header) {
            return null;
        }
        $wanted = [];
        foreach (explode(',', mb_substr($header, 0, 300)) as $i => $part) {
            [$tag, $q] = array_pad(explode(';q=', trim($part), 2), 2, '1');
            $primary = strtolower(explode('-', trim($tag))[0]);
            if (preg_match('/^[a-z]{2,3}$/', $primary) && is_numeric($q)) {
                $wanted[] = [$primary, (float) $q, $i];
            }
        }
        usort($wanted, fn ($a, $b) => [$b[1], $a[2]] <=> [$a[1], $b[2]]);
        foreach ($wanted as [$primary]) {
            if (self::isSupported($primary)) {
                return $primary;
            }
        }

        return null;
    }
}
