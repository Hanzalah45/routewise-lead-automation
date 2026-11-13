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
// Connection watch: tell admins when a lead source is broken or has gone quiet (a silent failure would make the missed-lead report lie).
Schedule::command('sources:watch')->hourly()->withoutOverlapping();
// The Monday report: runs every hour and sends only on Monday morning in each workspace's own time, once a week.
Schedule::command('report:monday')->hourly()->withoutOverlapping();
// Every morning in each workspace's own time: owners are told which leads they contacted but gave no next step.
Schedule::command('leads:next-steps')->hourly()->withoutOverlapping();
// Planned follow-ups: remind the owner when one falls due, tell the manager when it is still open an hour later.
Schedule::command('followups:check')->everyMinute()->withoutOverlapping();

Schedule::command('meetings:remind')->everyMinute()->withoutOverlapping();
// Customers who booked on the public page get one reminder email about a day before.
Schedule::command('bookings:remind')->everyFifteenMinutes()->withoutOverlapping();

Schedule::command('outbox:deliver')->everyMinute()->withoutOverlapping();
// Copies of saved leads to each workspace's own tools (HubSpot, Pipedrive, a web address), with retries.
Schedule::command('connectors:deliver')->everyMinute()->withoutOverlapping();

Schedule::command('zoom:sync')->hourly()->withoutOverlapping();

// Old logs and abandoned uploads are cleared once a night.
Schedule::command('routewise:prune')->dailyAt('03:30')->withoutOverlapping();

// Paid periods that ran out make the workspace read-only.
Schedule::command('billing:expire')->hourly()->withoutOverlapping();

// The scheduler proves it is alive: the health check reads this heartbeat. Then a health check every 5 minutes emails the operator when something is wrong.
Schedule::call(fn () => \App\Services\Health\HealthCheck::beat())->everyMinute()->name('heartbeat');
Schedule::command('routewise:health --alert')->everyFiveMinutes()->withoutOverlapping()->when(fn () => filled(config('routewise.health.alert_email')));

// Encrypted backup every night and a restore drill every week, only once an operator has set a backup passphrase.
Schedule::command('routewise:backup')->dailyAt('02:30')->withoutOverlapping()->when(fn () => strlen((string) config('routewise.backup.passphrase')) >= 16);
Schedule::command('routewise:backup-verify')->weeklyOn(0, '04:00')->withoutOverlapping()->when(fn () => strlen((string) config('routewise.backup.passphrase')) >= 16);

if (config('routewise.public_demo')) {
    Schedule::command('routewise:demo-reset')->dailyAt('03:00');
}
