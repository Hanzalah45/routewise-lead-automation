<?php

namespace App\Services\Leads;

use App\Services\Leads\Import\LeadImportReader;
use Carbon\CarbonImmutable;

/**
 * "How fast does your team really reply?" from a plain file of past leads: when each one arrived and when somebody first replied.
 * It reads the file and counts. It saves nothing as leads and never contacts anyone. Only what the dates in the file say is counted:
 * a blank reply time means "no reply recorded", and money is shown as the value of leads that waited, never as lost revenue.
 */
class ReplyAudit
{
    /** The ways a column is commonly named, lower case. */
    private const SYNONYMS = [
        'received' => ['received', 'received at', 'created', 'created at', 'created time', 'date', 'date received', 'lead date', 'enquiry date', 'inquiry date', 'submitted', 'submitted at', 'timestamp', 'time', 'arrived'],
        'replied' => ['first reply', 'first reply at', 'replied', 'replied at', 'first response', 'first response at', 'responded', 'responded at', 'contacted', 'contacted at', 'first contact', 'first contact at', 'reply time', 'first contacted'],
        'name' => ['name', 'full name', 'lead', 'lead name', 'customer', 'contact', 'contact name', 'client'],
        'value' => ['value', 'deal value', 'amount', 'estimated value', 'budget', 'price', 'worth'],
    ];

    public const MAX_ROWS = LeadImportReader::MAX_ROWS;

    public function __construct(private readonly LeadImportReader $reader) {}

    /** @param list<string> $headers @return array{received:?string,replied:?string,name:?string,value:?string} */
    public function guessColumns(array $headers): array
    {
        $guess = ['received' => null, 'replied' => null, 'name' => null, 'value' => null];
        foreach ($guess as $key => $_) {
            foreach ($headers as $header) {
                $clean = mb_strtolower(trim(preg_replace('/[_\-]+/', ' ', $header)));
                if (in_array($clean, self::SYNONYMS[$key], true) && ! in_array($header, $guess, true)) {
                    $guess[$key] = $header;
                    break;
                }
            }
        }

        return $guess;
    }

    /**
     * @param  array{received:string,replied:?string,name:?string,value:?string}  $cols
     * @return array<string,mixed>
     */
    public function run(string $path, array $cols, bool $dayFirst): array
    {
        $total = 0;
        $answered = [];          // minutes from arrival to first reply
        $neverReplied = 0;
        $unreadable = 0;         // arrival time missing or not a date, or the reply is before the arrival
        $buckets = ['5 minutes' => 0, '1 hour' => 0, '1 day' => 0, 'later' => 0];
        $waited = [];            // leads with no reply, or one after more than a day: for the "waited longest" list
        $valueWaiting = 0.0;
        $waitingWithValue = 0;
        $waitingNoValue = 0;
        $hasValue = $cols['value'] !== null;
        $truncated = false;

        foreach ($this->reader->rows($path) as $line => $row) {
            if ($total >= self::MAX_ROWS) {
                $truncated = true;   // never cut a file silently: the page says how many rows were read

                break;
            }
            $total++;
            $in = $this->time($row[$cols['received']] ?? '', $dayFirst);
            if (! $in) {
                $unreadable++;

                continue;
            }
            $replyText = $cols['replied'] !== null ? trim((string) ($row[$cols['replied']] ?? '')) : '';
            $out = $replyText === '' ? null : $this->time($replyText, $dayFirst);
            if ($replyText !== '' && (! $out || $out->lt($in))) {
                $unreadable++;

                continue;
            }

            $minutes = $out ? $in->diffInMinutes($out) : null;
            $slow = $minutes === null || $minutes > 1440;

            if ($minutes === null) {
                $neverReplied++;
            } else {
                $answered[] = $minutes;
                $buckets[match (true) { $minutes <= 5 => '5 minutes', $minutes <= 60 => '1 hour', $minutes <= 1440 => '1 day', default => 'later' }]++;
            }

            if ($slow) {
                $amount = $hasValue ? $this->number($row[$cols['value']] ?? '') : null;
                if ($amount !== null) {
                    $valueWaiting += $amount;
                    $waitingWithValue++;
                } else {
                    $waitingNoValue++;
                }
                $waited[] = ['line' => $line, 'name' => $cols['name'] ? mb_substr((string) ($row[$cols['name']] ?? ''), 0, 60) : 'Line '.$line, 'minutes' => $minutes, 'replied' => $minutes !== null, 'value' => $amount];
            }
        }

        // Leads nobody replied to come first (biggest value first), then the slowest replies. A file of old leads says nothing about "how long they have waited since".
        usort($waited, fn ($a, $b) => [$a['replied'], $a['replied'] ? -$a['minutes'] : -($a['value'] ?? 0)] <=> [$b['replied'], $b['replied'] ? -$b['minutes'] : -($b['value'] ?? 0)]);
        sort($answered);
        $counted = $total - $unreadable;

        return [
            'total' => $total,
            'counted' => $counted,
            'unreadable' => $unreadable,
            'replied' => count($answered),
            'never' => $neverReplied,
            'buckets' => $buckets,
            'median' => $answered ? $this->median($answered) : null,
            'slow' => $neverReplied + $buckets['later'],
            'hasValue' => $hasValue,
            'valueWaiting' => $valueWaiting,
            'waitingWithValue' => $waitingWithValue,
            'waitingNoValue' => $waitingNoValue,
            'longest' => array_slice($waited, 0, 10),
            'hasReplyColumn' => $cols['replied'] !== null,
            'truncated' => $truncated,
        ];
    }

    /** "3 min", "2 h 10 min", "4 days": a wait in words. */
    public static function words(?int $minutes): string
    {
        if ($minutes === null) {
            return 'no reply';
        }
        if ($minutes < 1) {
            return 'under a minute';
        }
        if ($minutes < 60) {
            return $minutes.' min';
        }
        if ($minutes < 1440) {
            $h = intdiv($minutes, 60);
            $m = $minutes % 60;

            return $h.' h'.($m ? ' '.$m.' min' : '');
        }
        $d = intdiv($minutes, 1440);

        return $d.' '.($d === 1 ? 'day' : 'days');
    }

    /** @param list<int> $sorted */
    private function median(array $sorted): int
    {
        $n = count($sorted);

        return $n % 2 ? $sorted[intdiv($n, 2)] : (int) round(($sorted[$n / 2 - 1] + $sorted[$n / 2]) / 2);
    }

    private function time(string $text, bool $dayFirst): ?CarbonImmutable
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 40) {
            return null;
        }
        // 03/04/2026 is ambiguous: the person says which comes first.
        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4}|\d{2})(.*)$#', $text, $m)) {
            [$a, $b] = $dayFirst ? [(int) $m[1], (int) $m[2]] : [(int) $m[2], (int) $m[1]];
            $year = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];
            if (! checkdate($b, $a, $year)) {
                return null;
            }
            $text = sprintf('%04d-%02d-%02d%s', $year, $b, $a, $m[4]);
        }
        try {
            return CarbonImmutable::parse($text);
        } catch (\Throwable) {
            return null;
        }
    }

    private function number(string $text): ?float
    {
        $clean = preg_replace('/[^0-9.,]/', '', $text);
        if ($clean === '' || $clean === null) {
            return null;
        }
        $clean = str_contains($clean, ',') && str_contains($clean, '.') ? str_replace(',', '', $clean) : str_replace(',', '', $clean);

        return is_numeric($clean) ? (float) $clean : null;
    }
}
