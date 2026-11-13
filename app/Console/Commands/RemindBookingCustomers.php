<?php

namespace App\Console\Commands;

use App\Services\Booking\CustomerReminders;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class RemindBookingCustomers extends Command
{
    protected $signature = 'bookings:remind';

    protected $description = 'Email customers who booked on the public page about their visit, about a day before.';

    public function handle(CustomerReminders $reminders): int
    {
        $ids = Tenancy::withBookingReminders();
        $n = Tenancy::each($ids, fn () => $reminders->run());
        $this->info(now()->format('H:i:s')." {$n} booking reminder(s).");

        return self::SUCCESS;
    }
}
