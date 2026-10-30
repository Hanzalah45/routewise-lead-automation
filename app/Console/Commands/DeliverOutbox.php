<?php

namespace App\Console\Commands;

use App\Services\Notifications\OutboxDelivery;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class DeliverOutbox extends Command
{
    protected $signature = 'outbox:deliver';

    protected $description = 'Send pending notifications by email or Slack, and record exactly what happened to each.';

    public function handle(OutboxDelivery $delivery): int
    {
        $totals = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'pending' => 0];
        Tenancy::each(Tenancy::withPendingOutbox(), function () use ($delivery, &$totals) {
            foreach ($delivery->run() as $k => $n) {
                $totals[$k] += $n;
            }

            return 0;
        });
        $this->info(now()->format('H:i:s')." sent {$totals['sent']}, skipped {$totals['skipped']}, failed {$totals['failed']}, to retry {$totals['pending']}.");

        return self::SUCCESS;
    }
}
