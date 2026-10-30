<?php

namespace App\Actions\Leads;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\LeadImport;
use App\Models\User;
use App\Services\Leads\Import\LeadImportAnalyzer;
use App\Services\Leads\Import\LeadImportReader;
use App\Support\CurrentWorkspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Step one: keep the uploaded file, read its header and count its rows. Nothing becomes a lead yet. */
class StartLeadImport
{
    public function __construct(private readonly LeadImportReader $reader, private readonly LeadImportAnalyzer $analyzer, private readonly CurrentWorkspace $workspace) {}

    public function handle(UploadedFile $file, User $actor): LeadImport
    {
        $uuid = (string) Str::uuid();
        $isXlsx = strtolower($file->getClientOriginalExtension()) === 'xlsx';
        $dir = 'lead-imports/'.$this->workspace->id();
        if ($isXlsx) {
            // Excel is turned into a CSV file straight away; the Excel file itself is never kept.
            Storage::disk('local')->makeDirectory($dir);
            $path = $dir.'/'.$uuid.'.csv';
            $full = Storage::disk('local')->path($path);
            try {
                app(\App\Services\Leads\Import\XlsxToCsv::class)->convert($file->getRealPath(), $full);
            } catch (\RuntimeException $e) {
                Storage::disk('local')->delete($path);

                throw RuleViolation::because($e->getMessage());
            }
        } else {
            $path = Storage::disk('local')->putFileAs($dir, $file, $uuid.'.csv');
            $full = Storage::disk('local')->path($path);
        }

        $headers = $this->reader->headers($full);
        $rows = $headers === [] ? 0 : $this->reader->countRows($full);
        $refusal = match (true) {
            $headers === [] => 'The file is empty.',
            $rows === 0 => 'The file has a header but no rows.',
            $rows > LeadImportReader::MAX_ROWS => 'The file has '.number_format($rows).' rows. The limit is '.number_format(LeadImportReader::MAX_ROWS).' per file; split it into smaller files.',
            default => null,
        };
        if ($refusal) {
            Storage::disk('local')->delete($path);   // nothing is kept from a file that was refused

            throw RuleViolation::because($refusal);
        }

        $import = LeadImport::create([
            'uuid' => $uuid, 'user_id' => $actor->id, 'filename' => mb_substr($file->getClientOriginalName(), 0, 190), 'path' => $path,
            'headers' => $headers, 'total_rows' => $rows, 'mapping' => $this->analyzer->guessMapping($headers),
        ]);
        AuditLog::record('leads.import_started', $actor, $import, ['file' => $import->filename, 'rows' => $rows]);

        return $import;
    }
}
