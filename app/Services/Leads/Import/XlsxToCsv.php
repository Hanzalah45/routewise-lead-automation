<?php

namespace App\Services\Leads\Import;

use XMLReader;
use ZipArchive;

/**
 * Turns the first sheet of an Excel (.xlsx) file into a CSV file, so the rest of the import (mapping, review, rules) works on one format.
 * Values are read as Excel stored them: text as text, numbers as numbers. A date cell is a serial number in .xlsx, so a date column arrives as
 * a number: map such columns to nothing, or save the file as CSV. Formulas are not calculated (their last saved value is used).
 * Defences: only a zip with the expected parts, a cap on the unpacked size, no DOCTYPE or entity declarations in the XML, no network access.
 */
class XlsxToCsv
{
    public const MAX_UNPACKED_BYTES = 20 * 1024 * 1024;

    /** @throws \RuntimeException with a message safe to show to the person */
    public function convert(string $xlsxPath, string $csvPath): int
    {
        $zip = new ZipArchive();
        if ($zip->open($xlsxPath) !== true) {
            throw new \RuntimeException('This is not a valid Excel (.xlsx) file.');
        }
        try {
            $unpacked = 0;
            $sheetName = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $unpacked += (int) $stat['size'];
                if ($sheetName === null && preg_match('~^xl/worksheets/sheet\d+\.xml$~', $stat['name'])) {
                    $sheetName = $stat['name'];
                }
            }
            if ($unpacked > self::MAX_UNPACKED_BYTES) {
                throw new \RuntimeException('This Excel file is too large once unpacked. Save it as CSV and split it into smaller files.');
            }
            if ($zip->locateName('xl/workbook.xml') === false || $sheetName === null) {
                throw new \RuntimeException('This is not a valid Excel (.xlsx) file: it has no worksheet.');
            }
            $sheetName = $zip->locateName('xl/worksheets/sheet1.xml') !== false ? 'xl/worksheets/sheet1.xml' : $sheetName;

            $shared = $this->sharedStrings((string) $zip->getFromName('xl/sharedStrings.xml'));
            $sheet = (string) $zip->getFromName($sheetName);
        } finally {
            $zip->close();
        }

        return $this->writeCsv($sheet, $shared, $csvPath);
    }

    /** @return list<string> */
    private function sharedStrings(string $xml): array
    {
        if ($xml === '') {
            return [];
        }
        $reader = $this->open($xml);
        $strings = [];
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                $strings[] = $this->textOf($reader->readOuterXml());
            }
        }

        return $strings;
    }

    private function writeCsv(string $sheet, array $shared, string $csvPath): int
    {
        $reader = $this->open($sheet);
        $out = fopen($csvPath, 'w');
        $rows = 0;
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                continue;
            }
            $row = [];
            $node = new \SimpleXMLElement($reader->readOuterXml());
            foreach ($node->c as $c) {
                $col = $this->columnIndex((string) $c['r']);
                $type = (string) $c['t'];
                $value = match ($type) {
                    's' => $shared[(int) $c->v] ?? '',
                    'inlineStr' => $this->textOf($c->is->asXML() ?: ''),
                    'b' => ((string) $c->v) === '1' ? 'TRUE' : 'FALSE',
                    default => (string) $c->v,
                };
                $row[$col ?? count($row)] = $value;
            }
            if ($row !== []) {
                $filled = array_fill(0, max(array_keys($row)) + 1, '');
                foreach ($row as $i => $v) {
                    $filled[$i] = $v;
                }
                fputcsv($out, $filled);
                $rows++;
            }
        }
        fclose($out);

        return $rows;
    }

    private function open(string $xml): XMLReader
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new \RuntimeException('This Excel file contains content that is not allowed.');
        }
        $reader = new XMLReader();
        if (! $reader->XML($xml, null, LIBXML_NONET)) {
            throw new \RuntimeException('This is not a valid Excel (.xlsx) file.');
        }

        return $reader;
    }

    /** All the text of a shared string or inline string, including rich-text runs. */
    private function textOf(string $xml): string
    {
        $doc = @simplexml_load_string('<r xmlns:x="x">'.preg_replace('~^<\?xml[^>]*\?>~', '', $xml).'</r>', 'SimpleXMLElement', LIBXML_NONET);
        if ($doc === false) {
            return '';
        }
        $text = '';
        foreach ($doc->xpath('//*[local-name()="t"]') ?: [] as $t) {
            $text .= (string) $t;
        }

        return $text;
    }

    /** "C7" is column 2 (zero based); null when the cell has no usable reference. */
    private function columnIndex(string $ref): ?int
    {
        if (! preg_match('/^([A-Z]{1,3})\d+$/', $ref, $m)) {
            return null;
        }
        $n = 0;
        foreach (str_split($m[1]) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }
}
