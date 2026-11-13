<?php

namespace App\Services\Leads;

use App\Models\CustomField;
use Illuminate\Support\Collection;

/** Checks what a person typed into the "details" of a lead against the workspace's own fields, and returns the clean values or the problems. */
class CustomValues
{
    /**
     * @param  Collection<int,CustomField>  $fields
     * @param  array<int|string,mixed>  $input  field id => typed value
     * @return array{values:array<string,mixed>, errors:array<string,string>}  values keyed by field id (empty ones left out), errors keyed "custom.{id}"
     */
    public static function clean(Collection $fields, array $input): array
    {
        $values = [];
        $errors = [];
        foreach ($fields as $f) {
            $raw = $input[$f->id] ?? null;
            if (is_array($raw)) {
                $errors["custom.{$f->id}"] = "{$f->name}: enter a single value.";

                continue;
            }
            $v = is_string($raw) ? trim(preg_replace('/\s+/u', ' ', $raw)) : (is_scalar($raw) ? trim((string) $raw) : '');
            if ($v === '') {
                continue;   // empty clears the value
            }
            switch ($f->kind) {
                case 'text':
                    if (mb_strlen($v) > CustomField::TEXT_MAX) {
                        $errors["custom.{$f->id}"] = "{$f->name}: at most ".CustomField::TEXT_MAX.' characters.';
                    } else {
                        $values[(string) $f->id] = $v;
                    }
                    break;
                case 'number':
                    // "1,250.5" and "1,250" use the comma for thousands; "12,5" and "1,25" use it as the decimal point.
                    $n = str_contains($v, '.') || preg_match('/^-?\d{1,3}(,\d{3})+$/', $v) ? str_replace(',', '', $v) : str_replace(',', '.', $v);
                    if (! preg_match('/^-?\d{1,12}(\.\d{1,4})?$/', $n)) {
                        $errors["custom.{$f->id}"] = "{$f->name}: enter a number, for example 250 or 12.5.";
                    } else {
                        $values[(string) $f->id] = $n;
                    }
                    break;
                case 'date':
                    if (! \Illuminate\Support\Carbon::hasFormat($v, 'Y-m-d') || \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $v)->format('Y-m-d') !== $v) {
                        $errors["custom.{$f->id}"] = "{$f->name}: enter a real date as year-month-day, for example 2026-12-31.";
                    } else {
                        $values[(string) $f->id] = $v;
                    }
                    break;
                case 'choice':
                    if (! in_array($v, (array) $f->options, true)) {
                        $errors["custom.{$f->id}"] = "{$f->name}: choose one of the listed options.";
                    } else {
                        $values[(string) $f->id] = $v;
                    }
                    break;
                case 'yes_no':
                    if (! in_array($v, ['1', '0', 'yes', 'no'], true)) {
                        $errors["custom.{$f->id}"] = "{$f->name}: choose yes or no.";
                    } else {
                        $values[(string) $f->id] = in_array($v, ['1', 'yes'], true) ? '1' : '0';
                    }
                    break;
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /** Tidies a typed list of options: one per line, trimmed, no empties or repeats, each 1 to 40 characters. @return array{0:list<string>,1:?string} options and an error */
    public static function options(string $text): array
    {
        $lines = collect(preg_split('/\R/u', $text) ?: [])->map(fn ($l) => trim(preg_replace('/\s+/u', ' ', (string) $l)))->filter()->unique()->values();
        if ($lines->count() < 2) {
            return [[], 'Give at least two options, one per line.'];
        }
        if ($lines->count() > CustomField::MAX_OPTIONS) {
            return [[], 'At most '.CustomField::MAX_OPTIONS.' options.'];
        }
        if ($lines->contains(fn ($l) => mb_strlen($l) > 40)) {
            return [[], 'Each option is at most 40 characters.'];
        }

        return [$lines->all(), null];
    }
}
