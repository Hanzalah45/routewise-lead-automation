<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Calls\ZoomHistorySync;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class SyncZoomCalls extends Command
{
    protected $signature = 'zoom:sync {--days= : Read this many days back instead of from the last run}';

    protected $description = 'Read each connected workspace\'s call history from Zoom so missed webhooks are filled in.';

    public function handle(ZoomHistorySync $sync): int
    {
        $applied = $failed = 0;
        Tenancy::each(Tenancy::withZoomApi(), function () use ($sync, &$applied, &$failed) {
            try {
                $applied += $sync->run($this->option('days') !== null ? (int) $this->option('days') : null)['applied'];
                Setting::put('zoom.last_sync_error', null);
            } catch (\Throwable $e) {
                $failed++;
                Setting::put('zoom.last_sync_error', mb_substr($e->getMessage(), 0, 300));
            }

            return 0;
        });
        $this->info(now()->format('H:i:s')." {$applied} call(s) applied, {$failed} workspace(s) failed.");

        return self::SUCCESS;
    }
}
