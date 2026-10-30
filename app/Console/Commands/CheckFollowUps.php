<?php

namespace App\Console\Commands;

use App\Services\FollowUps\FollowUpMonitor;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class CheckFollowUps extends Command
{
    protected $signature = 'followups:check';

    protected $description = 'Remind owners of follow-ups that are due and tell the manager about those still open after the grace period.';

    public function handle(FollowUpMonitor $monitor): int
    {
        $reminded = $escalated = 0;
        Tenancy::each(Tenancy::withDueFollowUps(), function () use ($monitor, &$reminded, &$escalated) {
            $counts = $monitor->run();
            $reminded += $counts['reminded'];
            $escalated += $counts['escalated'];

            return $counts['reminded'] + $counts['escalated'];
        });
        $this->info(now()->format('H:i:s')." {$reminded} reminder(s), {$escalated} overdue alert(s).");

        return self::SUCCESS;
    }
}
