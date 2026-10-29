<?php

namespace App\Console\Commands;

use App\Actions\Billing\GrantPlan;
use App\Exceptions\RuleViolation;
use App\Models\Workspace;
use Illuminate\Console\Command;

class GrantPlanCommand extends Command
{
    protected $signature = 'routewise:grant-plan {workspace : workspace slug or uuid} {plan : starter or growth} {--days=30 : length of the paid period} {--reference=manual : an invoice or payment reference}';

    protected $description = 'Give a workspace a plan for a period (used while no payment provider is connected).';

    public function handle(GrantPlan $grant): int
    {
        $workspace = Workspace::where('slug', $this->argument('workspace'))->orWhere('uuid', $this->argument('workspace'))->first();
        if (! $workspace) {
            $this->error('No workspace with that slug or uuid.');

            return self::FAILURE;
        }

        try {
            $subscription = $grant->handle($workspace, (string) $this->argument('plan'), (int) $this->option('days'), (string) $this->option('reference'));
        } catch (RuleViolation $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("{$workspace->name} is on {$subscription->plan_key} until {$subscription->current_period_ends_at->toDateTimeString()}.");

        return self::SUCCESS;
    }
}
