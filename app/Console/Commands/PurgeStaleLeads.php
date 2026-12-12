<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Workspace;
use App\Services\Privacy\PersonData;
use App\Support\CurrentWorkspace;
use Illuminate\Console\Command;

/**
 * Storage limitation (GDPR Art. 5(1)(e)): erases the personal data on leads that were closed more than HIZFLOW_LEAD_RETENTION_DAYS ago.
 * The lead row stays, without the person, so counts and reply times in reports do not change. Does nothing while the setting is empty.
 */
class PurgeStaleLeads extends Command
{
    protected $signature = 'privacy:purge-stale-leads {--dry-run : report only, erase nothing}';

    protected $description = 'Erase the personal data of leads closed longer ago than the configured retention period (off unless HIZFLOW_LEAD_RETENTION_DAYS is set).';

    public function handle(PersonData $people, CurrentWorkspace $current): int
    {
        $days = config('hizflow.retention.lead_days');
        if ($days === null) {
            $this->line('Lead retention is off (HIZFLOW_LEAD_RETENTION_DAYS is not set).');

            return self::SUCCESS;
        }
        $cutoff = now()->subDays((int) $days);
        $dry = (bool) $this->option('dry-run');
        $total = 0;

        foreach (Workspace::where('is_demo', false)->cursor() as $workspace) {
            $count = $current->runAs($workspace, function () use ($people, $cutoff, $dry, $workspace) {
                $leads = Lead::query()->whereNull('erased_at')->whereNotNull('closed_at')->where('closed_at', '<', $cutoff)->orderBy('id')->get();
                if (! $dry) {
                    foreach ($leads as $lead) {
                        $people->eraseLead($lead, 'Retention period ended');
                    }
                    if ($leads->isNotEmpty()) {
                        AuditLog::record('privacy.retention_erased', null, null, ['leads' => $leads->count(), 'older_than_days' => (int) config('hizflow.retention.lead_days')], $workspace);
                    }
                }

                return $leads->count();
            });
            $total += $count;
        }

        $this->line(sprintf('%d closed lead(s) %s (closed more than %d days ago).', $total, $dry ? 'would be erased' : 'erased', $days));

        return self::SUCCESS;
    }
}
