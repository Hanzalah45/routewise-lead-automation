<?php

namespace App\Console\Commands;

use App\Models\Meeting;
use App\Services\Booking\CustomerReminders;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class RemindBookingCustomers extends Command
{
    protected $signature = 'bookings:remind';

    protected $description = 'Email customers who booked on the public page about their visit, about a day before.';

    public function handle(CustomerReminders $reminders): int
    {
        $ids = Meeting::withoutGlobalScope('workspace')->where('status', 'scheduled')->where('booked_via', 'page')->whereNull('customer_reminded_at')
            ->where('starts_at', '>', now())->where('starts_at', '<=', now()->addHours(CustomerReminders::HOURS_AHEAD))->where('created_at', '<=', now()->subHours(2))
            ->distinct()->limit(100)->pluck('workspace_id')->filter()->all();
        $n = Tenancy::each($ids, fn () => $reminders->run());
        $this->info(now()->format('H:i:s')." {$n} booking reminder(s).");

        return self::SUCCESS;
    }
}
