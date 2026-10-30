<?php

namespace App\Services\Leads\Import;

use Generator;

/** Reads an uploaded lead file (CSV) one row at a time, so a large file never has to fit in memory. */
class LeadImportReader
{
    public const MAX_ROWS = 5000;

    /** @return list<string> the header cells as written, trimmed, with repeated names made unique */
    public function headers(string $path): array
    {
        $handle = fopen($path, 'r');
        $delimiter = $this->delimiter($handle);
        $row = fgetcsv($handle, 0, $delimiter) ?: [];
        fclose($handle);

        $seen = [];
        $headers = [];
        foreach ($row as $i => $cell) {
            $name = trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell)) ?: 'Column '.($i + 1);
            $seen[$name] = ($seen[$name] ?? 0) + 1;
            $headers[] = $seen[$name] > 1 ? "{$name} ({$seen[$name]})" : $name;
        }

        return $headers;
    }

    /** @return Generator<int,array<string,string>> file line number => cells keyed by header; blank lines are skipped */
    public function rows(string $path): Generator
    {
        $handle = fopen($path, 'r');
        $delimiter = $this->delimiter($handle);
        $headers = $this->headers($path);
        fgetcsv($handle, 0, $delimiter);   // the header row
        $line = 1;
        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            if ($cells === [null] || count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            yield $line => array_combine($headers, array_pad(array_slice(array_map(fn ($c) => trim((string) $c), $cells), 0, count($headers)), count($headers), ''));
        }
        fclose($handle);
    }

    public function countRows(string $path): int
    {
        $n = 0;
        foreach ($this->rows($path) as $_) {
            $n++;
        }

        return $n;
    }

    /** Comma, semicolon or tab: whichever the first line uses most. */
    private function delimiter($handle): string
    {
        $first = (string) fgets($handle);
        rewind($handle);
        $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($counts);

        return array_key_first($counts) ?: ',';
    }
}
