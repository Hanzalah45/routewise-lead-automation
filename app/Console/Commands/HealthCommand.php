<?php

namespace App\Console\Commands;

use App\Services\Health\HealthCheck;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

class HealthCommand extends Command
{
    protected $signature = 'routewise:health {--alert : Email the operator when something is wrong (at most once an hour)}';

    protected $description = 'Check the database, scheduler, queue, migrations, backups and disk. Exit code 1 when anything needs attention.';

    public function handle(HealthCheck $health): int
    {
        $report = $health->run();
        $bad = [];
        foreach ($report['checks'] as $name => $check) {
            $ok = ($check['ok'] ?? true) === true;
            $this->line(($ok ? '  ok   ' : '  FAIL ').$name.(isset($check['detail']) ? ': '.$check['detail'] : ''));
            if (! $ok) {
                $bad[] = $name.(isset($check['detail']) ? ': '.$check['detail'] : '');
            }
        }
        $this->line('Overall: '.$report['status']);

        if ($bad !== [] && $this->option('alert')) {
            $this->notifyOperator($bad);
        }

        return $bad === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @param  list<string>  $bad */
    private function notifyOperator(array $bad): void
    {
        $to = (string) config('routewise.health.alert_email');
        if ($to === '' || ! Cache::add('routewise.health_alert_sent', 1, 3600)) {
            return;   // nobody to tell, or told within the last hour
        }
        $appUrl = (string) config('app.url');
        try {
            Mail::raw("Routewise needs attention ({$appUrl}):\n\n- ".implode("\n- ", $bad)."\n\nThis message repeats at most once an hour.", fn ($m) => $m->to($to)->subject('Routewise health: attention needed'));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
