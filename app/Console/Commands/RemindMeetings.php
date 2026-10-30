<?php

namespace App\Console\Commands;

use App\Services\Meetings\MeetingReminders;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class RemindMeetings extends Command
{
    protected $signature = 'meetings:remind';

    protected $description = 'Tell owners about meetings that start soon.';

    public function handle(MeetingReminders $reminders): int
    {
        $n = Tenancy::each(Tenancy::withMeetingsSoon(), fn () => $reminders->run());
        $this->info(now()->format('H:i:s')." {$n} meeting reminder(s).");

        return self::SUCCESS;
    }
}
