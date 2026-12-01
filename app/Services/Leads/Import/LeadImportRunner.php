<?php

namespace App\Services\Leads\Import;

use App\Actions\Leads\ReassignLead;
use App\Actions\Leads\SetLeadTemperature;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadImport;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Services\Billing\Entitlements;
use App\Services\Crm\CrmSyncService;
use App\Services\Leads\LeadPipeline;
use App\Support\CsvSafe;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use App\Support\Say;

/**
 * Runs a confirmed import, row by row, inside the current workspace. Every row ends up created, updated, skipped or failed, and every row that
 * was not created appears in the problems file with its reason; nothing is dropped silently.
 *
 * Rows go through the same pipeline as a webhook lead (spam and duplicate checks, score, route, response clock, CRM save), from a hidden
 * "Import" source, and no automatic first message goes out. Running it again after an interruption does not create anything twice: each row
 * has a fixed external id.
 */
class LeadImportRunner
{
    public function __construct(
        private readonly LeadImportReader $reader,
        private readonly LeadImportAnalyzer $analyzer,
        private readonly LeadPipeline $pipeline,
        private readonly CrmSyncService $crm,
        private readonly ReassignLead $reassign,
        private readonly SetLeadTemperature $temperature,
        private readonly Entitlements $entitlements,
    ) {}

    public function run(LeadImport $import): void
    {
        $import->forceFill(['status' => 'running', 'started_at' => $import->started_at ?? now(), 'fatal' => null])->save();
        $actor = $import->user;
        if (! $actor) {
            $this->fail($import, 'The person who started this import no longer exists.');

            return;
        }

        $options = $import->options ?? [];
        $policy = $options['duplicates'] ?? 'skip';
        $defaultOwner = ! empty($options['owner_id']) ? Owner::where('active', true)->find($options['owner_id']) : null;
        // Naming an owner in the file or the options is a reassignment: only people who may reassign leads can do it by import.
        $mayAssign = app(\App\Support\RecordVisibility::class)->canReassign($import->user ?? null);
        if (! $mayAssign) {
            $defaultOwner = null;
        }
        $defaultTemperature = $options['temperature'] ?? null;
        $live = (bool) ($options['start_clock'] ?? false);   // an imported list is not "waiting for a first reply" unless the person says it is
        $source = LeadSource::import();
        $owners = $this->analyzer->owners();
        $path = Storage::disk('local')->path($import->path);

        $problems = [];
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $seenEmail = $seenPhone = [];
        $rows = iterator_to_array($this->reader->rows($path), true);
        $rowChecks = [];
        foreach ($rows as $line => $row) {
            $rowChecks[$line] = $this->analyzer->check($this->analyzer->mapRow($row, $import->mapping ?? []), $owners);
        }
        $existing = $this->analyzer->existing(array_filter(array_column($rowChecks, 'email')), array_filter(array_column($rowChecks, 'phone')));

        $done = 0;
        foreach ($rows as $line => $row) {
            $c = $rowChecks[$line];
            $externalId = 'import-'.substr($import->uuid, 0, 8)."-{$line}";
            $problem = function (string $result, string $reason) use (&$problems, $line, $row) {   // by reference: an arrow function would add to a copy
                $problems[] = [$line, $result, $reason, $row];
            };

            if ($c['issues']) {
                $counts['failed']++;
                $problem('failed', implode(' ', $c['issues']));
            } elseif (($c['email'] && isset($seenEmail[$c['email']])) || ($c['phone'] && isset($seenPhone[$c['phone']]))) {
                $counts['skipped']++;
                $problem('skipped', 'The same email or phone appears earlier in this file.');
            } elseif (Lead::where('lead_source_id', $source->id)->where('external_id', $externalId)->exists()) {
                $counts['created']++;   // saved by an earlier run of this same import
            } else {
                $existingId = ($c['email'] ? ($existing['emails'][$c['email']] ?? null) : null) ?? ($c['phone'] ? ($existing['phones'][$c['phone']] ?? null) : null);
                if ($existingId && $policy === 'skip') {
                    $counts['skipped']++;
                    $problem('skipped', "Already a lead (#{$existingId}).");
                } elseif ($existingId && $policy === 'fill_blanks') {
                    $filled = $this->fillBlanks(Lead::visible()->find($existingId), $c['payload'], $import, $actor, $c['custom'] ?? []);
                    $filled ? $counts['updated']++ : $counts['skipped']++;
                    $filled ?: $problem('skipped', "Already a lead (#{$existingId}) and nothing was empty to fill.");
                } elseif (! $this->entitlements->canAdd('leads_per_month')) {
                    $counts['failed']++;
                    $problem('failed', 'The monthly lead limit of your plan is reached.');
                } else {
                    try {
                        $lead = $this->create($source, $c, $externalId, $import, $actor, $mayAssign ? ($c['owner'] ?? $defaultOwner) : null, $c['temperature'] ?? $defaultTemperature, $live);
                        $counts['created']++;
                        if ($lead->status === Lead::STATUS_DUPLICATE) {
                            $problem('created', "Saved as a linked duplicate of lead #{$lead->duplicate_of_id}.");
                        }
                    } catch (UniqueConstraintViolationException) {
                        $counts['created']++;
                    } catch (\Throwable $e) {
                        report($e);
                        $counts['failed']++;
                        $problem('failed', 'This row could not be saved: '.mb_substr($e->getMessage(), 0, 120));
                    }
                }
            }
            if (! $c['issues']) {
                $c['email'] && $seenEmail[$c['email']] = true;
                $c['phone'] && $seenPhone[$c['phone']] = true;
            }

            if (++$done % 25 === 0) {
                $import->forceFill(['processed_rows' => $done, 'created_count' => $counts['created'], 'updated_count' => $counts['updated'], 'skipped_count' => $counts['skipped'], 'failed_count' => $counts['failed']])->save();
            }
        }

        $errorsPath = $problems ? $this->writeProblems($import, $problems) : null;
        $import->forceFill([
            'status' => 'done', 'finished_at' => now(), 'processed_rows' => $done, 'created_count' => $counts['created'], 'updated_count' => $counts['updated'],
            'skipped_count' => $counts['skipped'], 'failed_count' => $counts['failed'], 'errors_path' => $errorsPath,
        ])->save();
        Storage::disk('local')->delete($import->path);   // the uploaded file holds personal data and is no longer needed
        AuditLog::record('leads.imported', $actor, null, ['file' => $import->filename, 'rows' => $done] + $counts);
    }

    public function fail(LeadImport $import, string $reason): void
    {
        $import->forceFill(['status' => 'failed', 'fatal' => mb_substr($reason, 0, 250), 'finished_at' => now()])->save();
    }

    /** @param  array<string,mixed>  $c */
    private function create(LeadSource $source, array $c, string $externalId, LeadImport $import, $actor, ?Owner $owner, ?string $temperature, bool $live = false): Lead
    {
        $lead = $this->pipeline->ingest($source, $c['payload'], $externalId, $live);
        $lead->update(['created_by' => $actor->id]);
        if (! empty($c['custom']) && $lead->erased_at === null) {
            $lead->forceFill(['custom' => $c['custom']])->save();   // the workspace's own fields from the file
        }
        $lead->record('imported', Say::t('Imported from :file by :name.', ['file' => $import->filename, 'name' => $actor->name]));

        if ($lead->status === Lead::STATUS_ROUTED) {
            $lead = $this->crm->sync($lead);
        }
        if ($owner && in_array($lead->status, [Lead::STATUS_ROUTED, Lead::STATUS_SYNCED, Lead::STATUS_RETRYING, Lead::STATUS_DEAD], true) && $lead->owner_id !== $owner->id) {
            $this->reassign->handle($lead->refresh(), $owner, $actor, 'Owner given in the import file');
        }
        if ($temperature) {
            $this->temperature->handle($lead->refresh(), $temperature, 'Given in the import file', $actor);
        }

        return $lead->refresh();
    }

    /** Fills only fields that are empty on the existing lead; nothing already there is overwritten. */
    private function fillBlanks(?Lead $lead, array $payload, LeadImport $import, $actor, array $custom = []): bool
    {
        if (! $lead) {
            return false;
        }
        $map = ['company' => 'company', 'job_title' => 'job_title', 'country' => 'country', 'message' => 'message'];
        $changes = [];
        foreach ($map as $payloadKey => $column) {
            if (isset($payload[$payloadKey]) && blank($lead->{$column})) {
                $changes[$column] = $payload[$payloadKey];
            }
        }
        if ($lead->first_name === null && ! empty($payload['name'])) {
            $parts = preg_split('/\s+/', trim($payload['name']), 2);
            $changes['first_name'] = $parts[0];
            $changes['last_name'] ??= $parts[1] ?? null;
        }
        $mine = $lead->custom ?? [];
        $newCustom = array_diff_key($custom, array_filter($mine, fn ($v) => $v !== null && $v !== ''));   // their value only where the lead has none
        if ($newCustom !== []) {
            $lead->forceFill(['custom' => $mine + $newCustom])->save();
            $names = \App\Models\CustomField::whereIn('id', array_keys($newCustom))->pluck('name')->all();
        }
        if ($changes === []) {
            if ($newCustom !== []) {
                $lead->record('import_filled', Say::t('Empty fields filled from :file by :name: :fields.', ['file' => $import->filename, 'name' => $actor->name, 'fields' => implode(', ', $names)]));
            }

            return $newCustom !== [];
        }

        $lead->update($changes);
        $lead->record('import_filled', Say::t('Empty fields filled from :file by :name: :fields.', ['file' => $import->filename, 'name' => $actor->name, 'fields' => implode(', ', array_keys($changes))]));

        return true;
    }

    /** @param  list<array{0:int,1:string,2:string,3:array<string,string>}>  $problems */
    private function writeProblems(LeadImport $import, array $problems): string
    {
        $path = 'lead-imports/'.$import->uuid.'-problems.csv';
        $headers = $import->headers;
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, ['line', 'result', 'reason', ...$headers]);
        foreach ($problems as [$line, $result, $reason, $row]) {
            fputcsv($handle, CsvSafe::row([$line, $result, $reason, ...array_map(fn ($h) => $row[$h] ?? '', $headers)]));
        }
        rewind($handle);
        Storage::disk('local')->put($path, stream_get_contents($handle));
        fclose($handle);

        return $path;
    }
}
