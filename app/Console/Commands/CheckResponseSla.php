<?php

namespace App\Console\Commands;

use App\Services\Engage\SlaService;
use App\Services\SchedulerHealth;
use Illuminate\Console\Command;

class CheckResponseSla extends Command
{
    protected $signature = 'sla:check {--limit=50 : Maximum leads to escalate per pass}';

    protected $description = 'Escalate leads whose first-response deadline has passed (reassign, alert the manager).';

    public function handle(SlaService $sla): int
    {
        $count = $sla->checkDue(null, (int) $this->option('limit'));
        SchedulerHealth::beat();
        $this->info(now()->format('H:i:s')." {$count} lead(s) escalated.");

        return self::SUCCESS;
    }
}
