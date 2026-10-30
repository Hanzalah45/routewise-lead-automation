<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Retries for leads whose CRM delivery failed. Run `php artisan schedule:work` (or a cron entry) alongside the app.
Schedule::command('leads:sync-pending')->everyMinute()->withoutOverlapping();
// Speed to lead: escalate leads whose first-response deadline passed.
Schedule::command('sla:check')->everyMinute()->withoutOverlapping();
// Planned follow-ups: remind the owner when one falls due, tell the manager when it is still open an hour later.
Schedule::command('followups:check')->everyMinute()->withoutOverlapping();

Schedule::command('meetings:remind')->everyMinute()->withoutOverlapping();

Schedule::command('outbox:deliver')->everyMinute()->withoutOverlapping();

Schedule::command('zoom:sync')->hourly()->withoutOverlapping();

// Paid periods that ran out make the workspace read-only.
Schedule::command('billing:expire')->hourly()->withoutOverlapping();

if (config('routewise.public_demo')) {
    Schedule::command('routewise:demo-reset')->dailyAt('03:00');
}
