<?php

namespace Tests\Support;

/**
 * Makes a believable file of past leads for a made-up business, and remembers the true answer, so the reply-speed check can be
 * proved against it. Same seed, same file. Mess is added on purpose: other date styles, blank cells, a reply dated before the lead,
 * values written as "$1,200" or "TBD", and a few leads nobody answered.
 */
class FakeLeadFile
{
    private const FIRST = ['Julia', 'Liam', 'Charlie', 'Dan', 'Amy', 'Claire', 'Gus', 'Anna', 'Ian', 'Sophie', 'Oscar', 'Leah', 'Matthew', 'Nora', 'Jack', 'Emma', 'Nathan', 'Rose', 'Lucy', 'Ethan', 'Ursula', 'Victor', 'Wendy', 'Mason', 'Ella'];
    private const LAST = ['Williams', 'Johnson', 'Ward', 'Davis', 'Stone', 'Turner', 'Lee', 'Adams', 'Peters', 'Miller', 'Young', 'Sullivan', 'Brown', 'Newton', 'Gardner', 'Scott', 'Wilson', 'Smith', 'Cole', 'Dawson'];

    /** Share of leads: replied within 5 min, within 1 h, within 1 day, later, never. Each business answers differently. */
    public const PROFILES = [
        'clinic' => [0.30, 0.30, 0.22, 0.08, 0.10],
        'home_services' => [0.10, 0.20, 0.25, 0.20, 0.25],
        'agency' => [0.05, 0.20, 0.40, 0.25, 0.10],
    ];

    /**
     * @return array{csv:string, truth:array<string,mixed>}
     */
    public static function make(string $profile, int $rows, int $seed = 1, string $dateStyle = 'iso', string $delimiter = ',', bool $mess = true): array
    {
        mt_srand($seed);
        $mix = self::PROFILES[$profile];
        $header = ['Name', 'Created', 'First reply', 'Value'];
        $lines = [implode($delimiter, $header)];

        $truth = ['total' => 0, 'counted' => 0, 'unreadable' => 0, 'replied' => 0, 'never' => 0,
            'buckets' => ['5 minutes' => 0, '1 hour' => 0, '1 day' => 0, 'later' => 0], 'minutes' => [], 'valueWaiting' => 0.0, 'waitingWithValue' => 0, 'waitingNoValue' => 0];

        $day0 = strtotime('2026-03-01 00:00:00 UTC');
        for ($i = 0; $i < $rows; $i++) {
            $arrive = $day0 + mt_rand(0, 29) * 86400 + mt_rand(7 * 3600, 21 * 3600) + mt_rand(0, 59) * 60;
            $name = self::FIRST[mt_rand(0, count(self::FIRST) - 1)].' '.self::LAST[mt_rand(0, count(self::LAST) - 1)];

            $roll = mt_rand(0, 9999) / 10000;
            $kind = $roll < $mix[0] ? 0 : ($roll < $mix[0] + $mix[1] ? 1 : ($roll < $mix[0] + $mix[1] + $mix[2] ? 2 : ($roll < $mix[0] + $mix[1] + $mix[2] + $mix[3] ? 3 : 4)));
            $minutes = match ($kind) {
                0 => mt_rand(0, 5),
                1 => mt_rand(6, 60),
                2 => mt_rand(61, 1440),
                3 => mt_rand(1441, 6 * 1440),
                4 => null,
            };

            $valueWritten = '';
            $valueNumber = null;
            if (mt_rand(0, 9) < 7) {
                $valueNumber = mt_rand(2, 80) * 50;
                $valueWritten = $mess ? match (mt_rand(0, 3)) { 0 => (string) $valueNumber, 1 => '$'.number_format($valueNumber), 2 => 'Rs '.number_format($valueNumber), 3 => number_format($valueNumber) } : (string) $valueNumber;
                if (str_contains($valueWritten, $delimiter)) {
                    $valueWritten = '"'.$valueWritten.'"';   // a spreadsheet quotes a cell that contains the separator
                }
            } elseif ($mess && mt_rand(0, 2) === 0) {
                $valueWritten = 'TBD';
            }

            $in = self::date($arrive, $dateStyle);
            $out = $minutes === null ? '' : self::date($arrive + $minutes * 60, $dateStyle);
            $unreadable = false;

            if ($mess) {
                $m = mt_rand(0, 99);
                if ($m === 0) {            // no arrival date at all
                    $in = '';
                    $unreadable = true;
                } elseif ($m === 1 && $minutes !== null) {   // a reply dated before the lead (typing slip)
                    $out = self::date($arrive - 3600, $dateStyle);
                    $unreadable = true;
                } elseif ($m === 2) {      // not a date
                    $in = 'yesterday-ish';
                    $unreadable = true;
                }
            }

            $truth['total']++;
            if ($unreadable) {
                $truth['unreadable']++;
            } else {
                $truth['counted']++;
                if ($minutes === null) {
                    $truth['never']++;
                } else {
                    $truth['replied']++;
                    $truth['minutes'][] = $minutes;
                    $truth['buckets'][match (true) { $minutes <= 5 => '5 minutes', $minutes <= 60 => '1 hour', $minutes <= 1440 => '1 day', default => 'later' }]++;
                }
                if ($minutes === null || $minutes > 1440) {
                    if ($valueNumber !== null) {
                        $truth['valueWaiting'] += $valueNumber;
                        $truth['waitingWithValue']++;
                    } else {
                        $truth['waitingNoValue']++;
                    }
                }
            }

            $lines[] = implode($delimiter, [$name, $in, $out, $valueWritten]);
        }

        sort($truth['minutes']);
        $n = count($truth['minutes']);
        $truth['median'] = $n === 0 ? null : ($n % 2 ? $truth['minutes'][intdiv($n, 2)] : (int) round(($truth['minutes'][$n / 2 - 1] + $truth['minutes'][$n / 2]) / 2));
        $truth['slow'] = $truth['never'] + $truth['buckets']['later'];
        unset($truth['minutes']);

        return ['csv' => implode("\n", $lines)."\n", 'truth' => $truth];
    }

    private static function date(int $ts, string $style): string
    {
        return match ($style) {
            'dmy' => gmdate('d/m/Y H:i', $ts),
            'words' => gmdate('j M Y g:i A', $ts),
            default => gmdate('Y-m-d H:i', $ts),
        };
    }
}
