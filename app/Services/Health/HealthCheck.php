<?php

namespace App\Services\Health;

use App\Models\BillingEvent;
use App\Models\Lead;
use App\Models\ProviderEvent;
use App\Services\Backup\BackupArchive;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Is HizFlow working, and if not, which part?" The answer an uptime monitor and the operator need, with no customer data in it: only
 * counts, ages and yes/no. Overall status: down (the database cannot be read), degraded (something needs attention), ok.
 */
class HealthCheck
{
    public const HEARTBEAT_KEY = 'hizflow.scheduler_heartbeat';

    /** @return array{status:string,checked_at:string,checks:array<string,array<string,mixed>>} */
    public function run(): array
    {
        $checks = [
            'database' => $this->database(),
            'scheduler' => $this->scheduler(),
            'queue' => $this->queue(),
            'migrations' => $this->migrations(),
            'backup' => $this->backup(),
            'disk' => $this->disk(),
            'mail' => $this->mail(),
        ];
        if ($checks['database']['ok']) {
            $checks['last_seen'] = $this->lastSeen();
        }

        $status = ! $checks['database']['ok'] ? 'down' : (collect($checks)->contains(fn ($c) => ($c['ok'] ?? true) === false) ? 'degraded' : 'ok');

        return ['status' => $status, 'checked_at' => now()->toIso8601String(), 'checks' => $checks];
    }

    public static function beat(): void
    {
        Cache::put(self::HEARTBEAT_KEY, now()->timestamp, 3600);
    }

    private function database(): array
    {
        try {
            $start = microtime(true);
            DB::select('select 1');

            return ['ok' => true, 'ms' => (int) round((microtime(true) - $start) * 1000)];
        } catch (Throwable) {
            return ['ok' => false, 'detail' => 'The database cannot be read.'];
        }
    }

    /** The scheduler writes a heartbeat every minute. Without it, SLA clocks, follow-up reminders and alerts silently stop. */
    private function scheduler(): array
    {
        $at = Cache::get(self::HEARTBEAT_KEY);
        if ($at === null) {
            return ['ok' => false, 'detail' => 'No scheduler heartbeat yet. Run `php artisan schedule:work` or add the cron entry.'];
        }
        $age = now()->timestamp - (int) $at;

        return ['ok' => $age <= 300, 'age_seconds' => $age] + ($age > 300 ? ['detail' => 'The scheduler has not run for over 5 minutes.'] : []);
    }

    private function queue(): array
    {
        if (config('queue.default') !== 'database') {
            return ['ok' => true, 'detail' => 'Queue driver is '.config('queue.default').'; no backlog to measure.'];
        }
        try {
            $waiting = (int) DB::table('jobs')->count();
            $oldest = DB::table('jobs')->min('created_at');
            $age = $oldest ? max(0, now()->timestamp - (int) $oldest) : 0;
            $failed = (int) DB::table('failed_jobs')->count();
            $ok = $age <= 600 && $failed < 10;

            return ['ok' => $ok, 'waiting' => $waiting, 'oldest_age_seconds' => $age, 'failed' => $failed]
                + (! $ok ? ['detail' => 'Jobs are waiting too long or many have failed. Is `php artisan queue:work` running?'] : []);
        } catch (Throwable) {
            return ['ok' => false, 'detail' => 'The queue tables cannot be read.'];
        }
    }

    private function migrations(): array
    {
        try {
            $migrator = app('migrator');
            $files = array_keys($migrator->getMigrationFiles([database_path('migrations')]));
            $pending = count(array_diff($files, $migrator->getRepository()->getRan()));

            return ['ok' => $pending === 0, 'pending' => $pending] + ($pending > 0 ? ['detail' => 'Run `php artisan migrate`.'] : []);
        } catch (Throwable) {
            return ['ok' => false, 'detail' => 'The migration state cannot be read.'];
        }
    }

    /** Only judged once an operator has set a backup passphrase: then the newest backup must be under 36 hours old. */
    private function backup(): array
    {
        if (strlen((string) config('hizflow.backup.passphrase')) < 16) {
            return ['ok' => true, 'configured' => false, 'detail' => 'No backup passphrase is set, so no backups are being taken.'];
        }
        $newest = app(BackupArchive::class)->newest((string) config('hizflow.backup.path'));
        if (! $newest) {
            return ['ok' => false, 'configured' => true, 'detail' => 'A passphrase is set but no backup exists yet.'];
        }
        clearstatcache(true, $newest);
        $hours = (int) floor((now()->timestamp - filemtime($newest)) / 3600);

        return ['ok' => $hours < 36, 'configured' => true, 'newest_age_hours' => $hours] + ($hours >= 36 ? ['detail' => 'The newest backup is over 36 hours old.'] : []);
    }

    private function disk(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if (! $free || ! $total) {
            return ['ok' => true, 'detail' => 'Disk space could not be read.'];
        }
        $percent = (int) round($free / $total * 100);
        $min = (int) config('hizflow.health.min_free_disk_percent', 10);

        return ['ok' => $percent >= $min, 'free_percent' => $percent] + ($percent < $min ? ['detail' => "Less than {$min}% of the disk is free."] : []);
    }

    private function mail(): array
    {
        $driver = (string) config('mail.default');
        $delivers = ! in_array($driver, ['log', 'array', 'null'], true);

        return ['ok' => true, 'driver' => $driver, 'delivers' => $delivers] + (! $delivers ? ['detail' => 'Emails are not leaving this server (the mail driver only records them).'] : []);
    }

    /** When each channel last brought something in. Information only: a quiet hour is not a fault. */
    private function lastSeen(): array
    {
        $at = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->toIso8601String() : null;

        return [
            'ok' => true,
            'lead_webhook' => $at(Lead::withoutGlobalScopes()->max('received_at')),
            'zoom_event' => $at(ProviderEvent::withoutGlobalScopes()->where('provider', 'zoom')->max('created_at')),
            'payment_event' => $at(BillingEvent::query()->max('created_at')),
        ];
    }
}
