<?php

namespace App\Services\Leads\Import;

use App\Models\Lead;
use App\Models\LeadImport;
use App\Models\Owner;
use App\Services\Leads\LeadNormalizer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Turns the rows of a file into leads without saving anything: maps columns, checks every field, and finds duplicates inside the file
 * and among the workspace's existing leads. The same checks run again, row by row, when the import is confirmed.
 */
class LeadImportAnalyzer
{
    public const SAMPLE = 25;

    public function __construct(private readonly LeadImportReader $reader, private readonly LeadNormalizer $normalizer) {}

    /** @var \Illuminate\Support\Collection<int,\App\Models\CustomField>|null */
    private ?Collection $customFields = null;

    /** The workspace's own fields, read once per import run. @return Collection<int,\App\Models\CustomField> */
    private function customFields(): Collection
    {
        return $this->customFields ??= \App\Models\CustomField::orderBy('position')->orderBy('id')->get();
    }

    private const SYNONYMS = [
        'name' => ['name', 'full name', 'fullname', 'contact', 'contact name', 'lead name'],
        'first_name' => ['first name', 'firstname', 'given name', 'first'],
        'last_name' => ['last name', 'lastname', 'surname', 'family name', 'last'],
        'email' => ['email', 'e-mail', 'email address', 'mail'],
        'phone' => ['phone', 'mobile', 'telephone', 'tel', 'phone number', 'cell', 'whatsapp', 'mobile number'],
        'country' => ['country', 'country code'],
        'company' => ['company', 'company name', 'organisation', 'organization', 'business', 'account'],
        'job_title' => ['job title', 'title', 'position', 'role', 'designation'],
        'message' => ['message', 'notes', 'note', 'comments', 'enquiry', 'inquiry', 'requirement', 'requirements'],
        'temperature' => ['temperature', 'hot warm cold', 'priority', 'rating'],
        'owner_email' => ['owner', 'owner email', 'assigned to', 'agent', 'agent email'],
        'consent' => ['consent', 'opt in', 'optin', 'agreed', 'permission'],
    ];

    /**
     * A first guess at which column holds which field, from the header names. A person confirms or corrects it on the next screen.
     *
     * @param  list<string>  $headers
     * @return array<string,string> target => header
     */
    public function guessMapping(array $headers): array
    {
        $mapping = [];
        foreach ($headers as $header) {
            $key = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($header)));
            foreach (self::SYNONYMS as $target => $names) {
                if (! isset($mapping[$target]) && in_array($key, $names, true)) {
                    $mapping[$target] = $header;
                    break;
                }
            }
        }
        if (isset($mapping['name'])) {
            unset($mapping['first_name'], $mapping['last_name']);   // one name column is enough
        }
        // A column named like one of the workspace's own fields goes to that field.
        foreach ($this->customFields() as $field) {
            $wanted = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($field->name)));
            foreach ($headers as $header) {
                if (! isset($mapping['custom_'.$field->id]) && $wanted !== '' && trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($header))) === $wanted && ! in_array($header, $mapping, true)) {
                    $mapping['custom_'.$field->id] = $header;
                }
            }
        }

        return $mapping;
    }
    /** @param  array<string,string>  $row  @param  array<string,?string>  $mapping target => file column
     * @return array<string,string> target => cell */
    public function mapRow(array $row, array $mapping): array
    {
        $out = [];
        foreach ($mapping as $target => $column) {
            if ($column !== null && $column !== '' && array_key_exists($column, $row) && trim((string) $row[$column]) !== '') {
                $out[$target] = trim((string) $row[$column]);
            }
        }

        return $out;
    }

    /**
     * @param  array<string,string>  $data  from mapRow()
     * @param  Collection<string,Owner>  $owners  keyed by lower-case email
     * @return array{payload:array<string,mixed>,custom:array<string,string>,issues:list<string>,email:?string,phone:?string,temperature:?string,owner:?Owner}
     */
    /** "Collins, David" (the way many spreadsheets write it) becomes "David Collins". Company endings like "Acme, Inc." are left alone. */
    public static function firstNameFirst(string $name): string
    {
        $name = trim($name);
        if (! preg_match('/^([^,\d]+),\s*([^,\d]+)$/u', $name, $m)) {
            return $name;
        }
        [$last, $first] = [trim($m[1]), trim($m[2])];
        if (preg_match('/^(inc|llc|ltd|co|corp|pvt|limited|gmbh|llp|plc|sons|and sons)\b\.?$/iu', $first) || str_word_count($last) > 2 || str_word_count($first) > 2) {
            return $name;
        }

        return $first.' '.$last;
    }

    public function check(array $data, Collection $owners): array
    {
        $issues = [];
        $name = $data['name'] ?? trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? ''));
        $name = self::firstNameFirst($name);
        if ($name === '') {
            $issues[] = 'The name is missing.';
        }
        if (! isset($data['email']) && ! isset($data['phone'])) {
            $issues[] = 'Enter an email address or a phone number.';
        }

        $n = $this->normalizer->normalise($data + ['name' => $name]);
        if (isset($data['email']) && $n['email_normalized'] === null) {
            $issues[] = 'The email address is not valid.';
        }
        if (isset($data['phone']) && $n['phone_e164'] === null) {
            $issues[] = 'The phone number is not valid. Include the country code, for example +44.';
        }
        if (isset($data['country']) && $n['country'] === null) {
            $issues[] = 'The country is not recognised. Use a two-letter code such as GB.';
        }

        $temperature = null;
        if (isset($data['temperature'])) {
            $temperature = strtolower($data['temperature']);
            if (! in_array($temperature, Lead::TEMPERATURES, true)) {
                $issues[] = 'The temperature must be Hot, Warm or Cold.';
                $temperature = null;
            }
        }

        $owner = null;
        if (isset($data['owner_email'])) {
            $owner = $owners->get(strtolower($data['owner_email']));
            if (! $owner) {
                $issues[] = 'No active owner has the email '.$data['owner_email'].'.';
            }
        }

        $consent = null;
        if (isset($data['consent'])) {
            $consent = match (strtolower($data['consent'])) { '1', 'yes', 'y', 'true' => true, '0', 'no', 'n', 'false' => false, default => 'bad' };
            if ($consent === 'bad') {
                $issues[] = 'Agreed to be contacted must be yes or no.';
                $consent = null;
            }
        }

        // The workspace's own fields: each cell is checked exactly like the same field typed on a lead page.
        $rawCustom = [];
        foreach ($data as $key => $cell) {
            if (str_starts_with((string) $key, 'custom_')) {
                $rawCustom[(int) substr((string) $key, 7)] = $cell;
            }
        }
        $custom = \App\Services\Leads\CustomValues::clean($this->customFields(), $rawCustom);
        array_push($issues, ...array_values($custom['errors']));

        $payload = array_filter([
            'name' => $name, 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null, 'country' => $data['country'] ?? null,
            'company' => $data['company'] ?? null, 'job_title' => $data['job_title'] ?? null, 'message' => $data['message'] ?? null, 'consent' => $consent,
        ], fn ($v) => $v !== null && $v !== '');

        return ['payload' => $payload, 'custom' => $custom['values'], 'issues' => $issues, 'email' => $n['email_normalized'], 'phone' => $n['phone_e164'], 'temperature' => $temperature, 'owner' => $owner];
    }

    /** Active owners of this workspace, keyed by lower-case email. */
    public function owners(): Collection
    {
        return Owner::where('active', true)->get()->keyBy(fn (Owner $o) => strtolower($o->email));
    }

    /**
     * Which of these emails and phones already belong to a lead (spam, duplicates and held leads are not counted, as at intake).
     *
     * @return array{emails:array<string,int>,phones:array<string,int>} key => id of the earliest lead
     */
    public function existing(array $emails, array $phones): array
    {
        $found = ['emails' => [], 'phones' => []];
        foreach (array_chunk(array_values(array_unique($emails)), 400) as $chunk) {
            Lead::visible()->whereIn('email_normalized', $chunk)->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD])->orderBy('id')
                ->get(['id', 'email_normalized'])->each(function ($l) use (&$found) {
                    $found['emails'][$l->email_normalized] ??= $l->id;
                });
        }
        foreach (array_chunk(array_values(array_unique($phones)), 400) as $chunk) {
            Lead::visible()->whereIn('phone_e164', $chunk)->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD])->orderBy('id')
                ->get(['id', 'phone_e164'])->each(function ($l) use (&$found) {
                    $found['phones'][$l->phone_e164] ??= $l->id;
                });
        }

        return $found;
    }

    /** @return array<string,mixed> counts and the first problems, ready to show in the preview and to keep on the import */
    public function analyse(LeadImport $import): array
    {
        $mapping = $import->mapping ?? [];
        $owners = $this->owners();
        $checked = [];
        foreach ($this->reader->rows(Storage::disk('local')->path($import->path)) as $line => $row) {
            $checked[$line] = $this->check($this->mapRow($row, $mapping), $owners) + ['row' => $row];
        }

        $existing = $this->existing(array_filter(array_column($checked, 'email')), array_filter(array_column($checked, 'phone')));
        $seenEmail = $seenPhone = [];
        $counts = ['total' => count($checked), 'ready' => 0, 'invalid' => 0, 'in_file_duplicates' => 0, 'existing_duplicates' => 0];
        $problems = [];
        $sample = [];

        foreach ($checked as $line => $c) {
            $problem = null;
            if ($c['issues']) {
                $counts['invalid']++;
                $problem = implode(' ', $c['issues']);
            } elseif (($c['email'] && isset($seenEmail[$c['email']])) || ($c['phone'] && isset($seenPhone[$c['phone']]))) {
                $counts['in_file_duplicates']++;
                $problem = 'The same email or phone appears earlier in this file.';
            } elseif (($c['email'] && isset($existing['emails'][$c['email']])) || ($c['phone'] && isset($existing['phones'][$c['phone']]))) {
                $counts['existing_duplicates']++;
                $problem = 'This person is already a lead.';
            } else {
                $counts['ready']++;
            }
            if (! $c['issues']) {
                $c['email'] && $seenEmail[$c['email']] = true;
                $c['phone'] && $seenPhone[$c['phone']] = true;
            }

            if ($problem && count($problems) < self::SAMPLE) {
                $problems[] = ['line' => $line, 'message' => $problem];
            }
            if (count($sample) < 8) {
                $sample[] = ['line' => $line, 'name' => $c['payload']['name'] ?? '', 'email' => $c['payload']['email'] ?? '', 'phone' => $c['payload']['phone'] ?? '', 'company' => $c['payload']['company'] ?? '',
                    'temperature' => $c['temperature'], 'owner' => $c['owner']?->name, 'problem' => $problem];
            }
        }

        return $counts + ['problems' => $problems, 'sample' => $sample];
    }
}
