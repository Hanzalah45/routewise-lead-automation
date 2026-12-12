<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Retries for leads whose CRM delivery failed. Run `php artisan schedule:work` (or a cron entry) alongside the app.
Schedule::command('leads:sync-pending')->everyMinute()->withoutOverlapping(10);
// Speed to lead: escalate leads whose first-response deadline passed.
Schedule::command('sla:check')->everyMinute()->withoutOverlapping(10);
// Connection watch: tell admins when a lead source is broken or has gone quiet (a silent failure would make the missed-lead report lie).
Schedule::command('sources:watch')->hourly()->withoutOverlapping(10);
// The Monday report: runs every hour and sends only on Monday morning in each workspace's own time, once a week.
Schedule::command('report:monday')->hourly()->withoutOverlapping(10);
// Every morning in each workspace's own time: owners are told which leads they contacted but gave no next step.
Schedule::command('leads:next-steps')->hourly()->withoutOverlapping(10);
// Planned follow-ups: remind the owner when one falls due, tell the manager when it is still open an hour later.
Schedule::command('automations:no-reply')->hourly()->withoutOverlapping(10);

Schedule::command('followups:check')->everyMinute()->withoutOverlapping(10);

Schedule::command('meetings:remind')->everyMinute()->withoutOverlapping(10);
// Customers who booked on the public page get one reminder email about a day before.
Schedule::command('bookings:remind')->everyFifteenMinutes()->withoutOverlapping(10);

Schedule::command('outbox:deliver')->everyMinute()->withoutOverlapping(10);
// Copies of saved leads to each workspace's own tools (HubSpot, Pipedrive, a web address), with retries.
Schedule::command('connectors:deliver')->everyMinute()->withoutOverlapping(10);

Schedule::command('zoom:sync')->hourly()->withoutOverlapping(10);

// Old logs and abandoned uploads are cleared once a night.
Schedule::command('hizflow:prune')->dailyAt('03:30')->withoutOverlapping(10);

// Paid periods that ran out make the workspace read-only.
Schedule::command('billing:expire')->hourly()->withoutOverlapping(10);
// Workspaces that ended 30 days ago are deleted (only when HIZFLOW_AUTO_DELETE=true); owners are warned a week before.
Schedule::command('privacy:purge-stale-leads')->dailyAt('04:30')->withoutOverlapping(10);
Schedule::command('workspaces:delete-ended')->dailyAt('04:10')->withoutOverlapping(10);

// The scheduler proves it is alive: the health check reads this heartbeat. Then a health check every 5 minutes emails the operator when something is wrong.
Schedule::call(fn () => \App\Services\Health\HealthCheck::beat())->everyMinute()->name('heartbeat');
Schedule::command('hizflow:health --alert')->everyFiveMinutes()->withoutOverlapping(10)->when(fn () => filled(config('hizflow.health.alert_email')));

// Encrypted backup every night and a restore drill every week, only once an operator has set a backup passphrase.
Schedule::command('hizflow:backup')->dailyAt('02:30')->withoutOverlapping(10)->when(fn () => strlen((string) config('hizflow.backup.passphrase')) >= 16);
Schedule::command('hizflow:backup-verify')->weeklyOn(0, '04:00')->withoutOverlapping(10)->when(fn () => strlen((string) config('hizflow.backup.passphrase')) >= 16);

if (config('hizflow.public_demo')) {
    Schedule::command('hizflow:demo-reset')->dailyAt('03:00');
}
