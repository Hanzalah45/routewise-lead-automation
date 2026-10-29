<?php

namespace App\Actions\Crm;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Crm\Native\ContactCsv;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ImportContacts
{
    public function __construct(private readonly ContactCsv $csv) {}

    /**
     * Rows that fail validation are skipped and reported. A file that is refused as a whole (no email column, too many rows)
     * saves nothing, even if it was refused part-way through.
     *
     * @return array{created:int,updated:int,skipped:int,errors:list<array{line:int,message:string}>,fatal:?string}
     */
    public function handle(UploadedFile $file, User $actor): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        DB::beginTransaction();
        try {
            $result = $this->csv->import($handle);
            $result['fatal'] ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            fclose($handle);
        }

        if (! $result['fatal']) {
            AuditLog::record('crm.contacts_imported', $actor, null, ['created' => $result['created'], 'updated' => $result['updated'], 'skipped' => $result['skipped']]);
        }

        return $result;
    }
}
