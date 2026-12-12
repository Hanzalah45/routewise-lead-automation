<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupArchive;
use Illuminate\Console\Command;
use Throwable;

class BackupCommand extends Command
{
    protected $signature = 'hizflow:backup {--keep= : How many backups to keep (default from config)}';

    protected $description = 'Write an encrypted backup of the whole database. Copy it somewhere else too: a backup on the same machine is not a backup.';

    public function handle(BackupArchive $archive): int
    {
        $dir = (string) config('hizflow.backup.path');
        try {
            [$path, $manifest] = $archive->create($dir);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $removed = $archive->prune($dir, (int) ($this->option('keep') ?: config('hizflow.backup.keep')));
        $this->info('Backup written: '.$path.' ('.number_format(filesize($path) / 1024, 1).' KB, '.array_sum($manifest['counts']).' rows, '.count($manifest['counts']).' tables).');
        $this->line('Old backups removed: '.$removed.'. Run `php artisan hizflow:backup-verify` to prove it restores.');

        return self::SUCCESS;
    }
}
