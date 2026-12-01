<?php

namespace App\Services\Crm\Native;

use App\Models\Contact;
use App\Services\Billing\Entitlements;
use App\Support\Countries;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Contact export and import as CSV.
 * Export neutralises spreadsheet formulas (a cell starting with = + - @ is prefixed with an apostrophe), so opening the file in a
 * spreadsheet cannot run anything. Import matches contacts by email (lower-cased), updates only the fields the file provides,
 * validates every row on its own and reports exactly which lines were skipped and why.
 */
class ContactCsv
{
    public const COLUMNS = ['first_name', 'last_name', 'email', 'phone', 'job_title', 'company', 'country'];
    public const MAX_ROWS = 1000;
    private const MAX_REPORTED_ERRORS = 25;

    public function __construct(private readonly ResolveCompany $companies, private readonly Entitlements $entitlements) {}

    /** @param  resource  $out */
    public function export($out): void
    {
        fputcsv($out, [...self::COLUMNS, 'owner', 'source', 'added']);
        Contact::visible()->with(['company', 'owner'])->orderBy('id')->chunk(500, function ($contacts) use ($out) {
            foreach ($contacts as $c) {
                fputcsv($out, array_map([$this, 'safe'], [
                    $c->first_name, $c->last_name, $c->email, $c->phone, $c->job_title, $c->company?->name, $c->country,
                    $c->owner?->name, $c->source, $c->created_at?->toDateString(),
                ]));
            }
        });
    }

    /** @param  resource  $handle
     * @return array{created:int,updated:int,skipped:int,errors:list<array{line:int,message:string}>,fatal:?string} */
    public function import($handle): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => [], 'fatal' => null];

        // Excel in many countries saves "CSV" with semicolons, and often in a Windows code page: both are understood.
        $start = ftell($handle);
        $firstLine = (string) fgets($handle);
        fseek($handle, $start);
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : (substr_count($firstLine, "\t") > substr_count($firstLine, ',') ? "\t" : ',');
        $utf8 = fn (array $cells) => array_map(fn ($c) => is_string($c) && ! mb_check_encoding($c, 'UTF-8') ? mb_convert_encoding($c, 'UTF-8', 'Windows-1252') : $c, $cells);

        $header = fgetcsv($handle, 0, $delimiter);
        $header = $header ? $utf8($header) : $header;
        if (! $header) {
            return ['fatal' => 'The file is empty.'] + $result;
        }
        $header = array_map(fn ($h) => str_replace([' ', '-'], '_', mb_strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)))), $header);
        if (! in_array('email', $header, true)) {
            return ['fatal' => 'The first row must be a header that includes an "email" column. Known columns: '.implode(', ', self::COLUMNS).'.'] + $result;
        }

        $line = 1;
        $rows = 0;
        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            $cells = $utf8($cells);
            $line++;
            if ($cells === [null] || count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;   // blank line
            }
            if (++$rows > self::MAX_ROWS) {
                return ['fatal' => 'The file has more than '.self::MAX_ROWS.' rows. Split it into smaller files.'] + $result;
            }
            $this->importRow($line, array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), '')), $result);
        }

        return $result;
    }

    /** @param  array<string,string>  $row */
    private function importRow(int $line, array $row, array &$result): void
    {
        $data = [];
        foreach (self::COLUMNS as $col) {
            if (array_key_exists($col, $row) && trim((string) $row[$col]) !== '') {
                $data[$col] = trim((string) preg_replace("/^'(?=[=+\-@])/", '', (string) $row[$col]));   // a file saved by an older export has a protective apostrophe in front
            }
        }
        if (isset($data['email'])) {
            $data['email'] = mb_strtolower($data['email']);
        }
        if (isset($data['country'])) {
            $data['country'] = strtoupper($data['country']);
        }

        $validator = Validator::make($data, [
            'email' => ['required_without:phone', 'nullable', 'email:rfc', 'max:190'],
            'first_name' => ['nullable', 'string', 'max:80'], 'last_name' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^(?=(?:\D*\d){6,15}\D*$)[+0-9 ().-]{6,40}$/'], 'job_title' => ['nullable', 'string', 'max:120'], 'company' => ['nullable', 'string', 'max:160'],
            'country' => ['nullable', Rule::in(array_keys(Countries::all()))],
        ], ['phone.regex' => __('The phone number must have 6 to 15 digits and only digits, spaces and + ( ) - .'), 'country.in' => __('The country must be a two-letter code such as PK or US.'), 'email.required_without' => 'Give an email address or a phone number.']);
        if ($validator->fails()) {
            $result['skipped']++;
            if (count($result['errors']) < self::MAX_REPORTED_ERRORS) {
                $result['errors'][] = ['line' => $line, 'message' => $validator->errors()->first()];
            }

            return;
        }

        // A member limited to their own records cannot read, so cannot overwrite, a contact that belongs to someone else.
        $existing = isset($data['email']) ? Contact::where('email', $data['email'])->first() : Contact::where('phone', $data['phone'])->first();
        if ($existing && ! app(\App\Support\RecordVisibility::class)->canRead($existing)) {
            $result['skipped']++;
            if (count($result['errors']) < self::MAX_REPORTED_ERRORS) {
                $result['errors'][] = ['line' => $line, 'message' => 'This email already belongs to a contact you cannot change.'];
            }

            return;
        }

        $contact = $existing ?? new Contact(['email' => $data['email'] ?? null]);
        $isNew = ! $contact->exists;
        if ($isNew && ! $this->entitlements->canAdd('contacts')) {
            $result['skipped']++;
            if (count($result['errors']) < self::MAX_REPORTED_ERRORS) {
                $result['errors'][] = ['line' => $line, 'message' => 'The contact limit of your plan is reached.'];
            }

            return;
        }

        $company = $this->companies->handle($data['company'] ?? null);
        unset($data['company']);
        if ($isNew) {
            $contact->source = 'import';
            $contact->created_by = auth()->id();
            $contact->owner_id = app(\App\Support\RecordVisibility::class)->defaultOwnerId(null);
        }
        $contact->fill($data + ($company ? ['company_id' => $company->id] : []))->save();
        $result[$isNew ? 'created' : 'updated']++;
    }

    private function safe(?string $cell): string
    {
        $cell = (string) $cell;

        return \App\Support\CsvSafe::risky($cell) ? "'".$cell : $cell;
    }
}
