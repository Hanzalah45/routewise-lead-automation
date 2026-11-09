<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupArchive;
use App\Services\Backup\RestoreCheck;
use Illuminate\Console\Command;

class BackupVerifyCommand extends Command
{
    protected $signature = 'routewise:backup-verify {file? : A backup file (default: the newest one)}';

    protected $description = 'Restore a backup into a throw-away database and check it. Never touches the live database.';

    public function handle(BackupArchive $archive, RestoreCheck $check): int
    {
        $file = $this->argument('file') ?: $archive->newest((string) config('routewise.backup.path'));
        if (! $file) {
            $this->error('No backup found. Run `php artisan routewise:backup` first.');

            return self::FAILURE;
        }
        $this->line('Checking '.$file);
        $failed = false;
        foreach ($check->run($file) as $r) {
            $this->line(($r['ok'] ? '  PASS ' : '  FAIL ').$r['check'].($r['detail'] !== '' ? ': '.$r['detail'] : ''));
            $failed = $failed || ! $r['ok'];
        }
        $failed ? $this->error('RESTORE CHECK FAILED') : $this->info('RESTORE CHECK PASSED');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
