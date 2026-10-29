<?php

namespace App\Console\Commands;

use App\Actions\Billing\ExpireSubscriptions;
use Illuminate\Console\Command;

class ExpireSubscriptionsCommand extends Command
{
    protected $signature = 'billing:expire';

    protected $description = 'Move workspaces whose paid period has ended to read-only.';

    public function handle(ExpireSubscriptions $expire): int
    {
        $this->info($expire->handle().' workspace(s) expired.');

        return self::SUCCESS;
    }
}
