<?php

namespace App\Console\Commands;

use App\Services\Connectors\ConnectorPush;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class DeliverConnectors extends Command
{
    protected $signature = 'connectors:deliver';

    protected $description = 'Send queued lead copies to each workspace\'s own tools (HubSpot, Pipedrive, web address) and retry the ones that failed.';

    public function handle(ConnectorPush $push): int
    {
        $n = Tenancy::each(Tenancy::withDueConnectorDeliveries(), fn () => $push->runDue());
        $this->info(now()->format('H:i:s')." {$n} connector copie(s) attempted.");

        return self::SUCCESS;
    }
}
