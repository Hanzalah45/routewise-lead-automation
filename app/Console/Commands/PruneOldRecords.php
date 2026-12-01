<?php

namespace App\Console\Commands;

use App\Models\LeadImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps the busiest log-like tables, and uploaded files nobody finished using, from growing without end.
 * Leads, their history, deals, contacts and the audit log are never touched here.
 */
class PruneOldRecords extends Command
{
    protected $signature = 'routewise:prune';

    protected $description = 'Delete old delivery logs, CRM attempt logs, mock CRM requests, sent alerts and abandoned import files.';

    public function handle(): int
    {
        $report = [];
        $report['webhook deliveries (30 days)'] = DB::table('webhook_deliveries')->where('created_at', '<', now()->subDays(30))->delete();
        $report['CRM attempt logs (90 days)'] = DB::table('crm_sync_attempts')->where('created_at', '<', now()->subDays(90))->delete();
        $report['mock CRM requests (7 days)'] = DB::table('mock_crm_requests')->where('created_at', '<', now()->subDays(7))->delete();
        $report['finished alerts (90 days)'] = DB::table('outbox_messages')->whereIn('status', ['sent', 'skipped', 'failed'])->where('created_at', '<', now()->subDays(90))->delete();

        $report['trash (30 days)'] = app(\App\Services\Crm\Trash::class)->purgeExpired();
        $report['lead merge undo copies (30 days)'] = DB::table('lead_merges')->where('created_at', '<', now()->subDays(\App\Models\LeadMerge::DAYS))->delete();

        // A file that was uploaded but never confirmed, or one that failed, is not needed after a day (finished imports keep their result, not the file).
        $files = 0;
        foreach (LeadImport::withoutGlobalScopes()->whereIn('status', ['uploaded', 'mapped', 'failed', 'done'])->where('created_at', '<', now()->subDay())->whereNotNull('path')->where('path', '!=', '')->cursor() as $import) {
            if (Storage::disk('local')->exists($import->path)) {
                Storage::disk('local')->delete($import->path);
                $files++;
            }
        }
        $report['import files (1 day)'] = $files;

        foreach ($report as $what => $count) {
            $this->line(sprintf('%-32s %d', $what, $count));
        }

        return self::SUCCESS;
    }
}
