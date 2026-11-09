<?php

namespace App\Services\Backup;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * A full logical backup of the database in one encrypted file, written by plain queries so it works on any driver and inside a transaction.
 * The file is encrypted with a passphrase of its own (ROUTEWISE_BACKUP_PASSPHRASE), never with the application key, so losing one does not lose
 * the other. Encrypted columns inside the database stay encrypted with the application key: a restore needs the same APP_KEY as well.
 * Sessions, cache and the queue are left out on purpose (a restored queue could send things twice). Only meant for databases that fit in memory
 * (the limit below), which covers pilots; a larger database should also use its provider's own snapshots.
 */
class BackupArchive
{
    public const SKIP = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'sqlite_sequence'];

    private const MAGIC = "RWBAK1\n";

    private const MAX_BYTES = 512 * 1024 * 1024;

    /** @return list<string> */
    public function tables(): array
    {
        $names = array_map(fn ($t) => $t['name'], Schema::getTables());
        $names = array_values(array_diff($names, self::SKIP));
        sort($names);

        return $names;
    }

    /** @return array{0:string,1:array<string,mixed>} the file path and its manifest */
    public function create(string $dir): array
    {
        $this->encrypter();   // fails early when the passphrase is missing or short
        $data = [];
        $counts = [];
        $byWorkspace = [];

        foreach ($this->tables() as $table) {
            $columns = Schema::getColumnListing($table);
            $rows = [];
            foreach (DB::table($table)->cursor() as $row) {
                $row = (array) $row;
                $rows[] = array_map(fn ($c) => $this->encode($row[$c] ?? null), $columns);
            }
            $data[$table] = ['columns' => $columns, 'rows' => $rows];
            $counts[$table] = count($rows);
            if (in_array('workspace_id', $columns, true)) {
                $byWorkspace[$table] = DB::table($table)->whereNotNull('workspace_id')->groupBy('workspace_id')
                    ->selectRaw('workspace_id as w, count(*) as c')->pluck('c', 'w')->map(fn ($c) => (int) $c)->all();
            }
        }

        $dataJson = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($dataJson) > self::MAX_BYTES) {
            throw new RuntimeException('The database is too large for this backup method; use the database provider\'s own snapshots as well.');
        }
        $manifest = [
            'format' => 1,
            'created_at' => now()->toIso8601String(),
            'driver' => DB::connection()->getDriverName(),
            'sha256' => hash('sha256', $dataJson),
            'migrations' => (int) DB::table('migrations')->count(),
            'counts' => $counts,
            'by_workspace' => $byWorkspace,
        ];

        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("Cannot create the backup folder {$dir}.");
        }
        $path = rtrim($dir, '/\\').DIRECTORY_SEPARATOR.'routewise-'.now()->format('Ymd-His').'.rwbak';
        $this->write($path, $manifest, $dataJson);

        return [$path, $manifest];
    }

    /** Writes an archive from a manifest and the data JSON. Public so a test can make a deliberately wrong one. */
    public function write(string $path, array $manifest, string $dataJson): void
    {
        $payload = json_encode(['manifest' => $manifest, 'data_json' => $dataJson], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $bytes = self::MAGIC.$this->encrypter()->encrypt(gzencode($payload, 6), false);
        if (file_put_contents($path, $bytes, LOCK_EX) === false) {
            throw new RuntimeException("Cannot write {$path}.");
        }
        @chmod($path, 0600);
    }

    /** @return array{manifest:array<string,mixed>,data_json:string,data:array<string,array{columns:list<string>,rows:list<list<mixed>>}>} */
    public function read(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("No such backup file: {$path}");
        }
        $bytes = (string) file_get_contents($path);
        if (! str_starts_with($bytes, self::MAGIC)) {
            throw new RuntimeException('This is not a Routewise backup file.');
        }
        try {
            $gz = $this->encrypter()->decrypt(substr($bytes, strlen(self::MAGIC)), false);
        } catch (DecryptException) {
            throw new RuntimeException('Wrong passphrase, or the file is damaged.');
        }
        $payload = json_decode((string) gzdecode($gz), true);
        if (! is_array($payload) || ! isset($payload['manifest'], $payload['data_json'])) {
            throw new RuntimeException('The backup file is damaged.');
        }
        if (! hash_equals((string) ($payload['manifest']['sha256'] ?? ''), hash('sha256', $payload['data_json']))) {
            throw new RuntimeException('The backup data does not match its checksum: the file is damaged.');
        }

        return ['manifest' => $payload['manifest'], 'data_json' => $payload['data_json'], 'data' => json_decode($payload['data_json'], true)];
    }

    /** Keeps the newest $keep backups in the folder and deletes the rest. @return int how many were deleted */
    public function prune(string $dir, int $keep): int
    {
        $files = glob(rtrim($dir, '/\\').DIRECTORY_SEPARATOR.'routewise-*.rwbak') ?: [];
        rsort($files);
        $deleted = 0;
        foreach (array_slice($files, max(1, $keep)) as $old) {
            if (@unlink($old)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    public function newest(string $dir): ?string
    {
        $files = glob(rtrim($dir, '/\\').DIRECTORY_SEPARATOR.'routewise-*.rwbak') ?: [];
        rsort($files);

        return $files[0] ?? null;
    }

    public function decodeValue(mixed $value): mixed
    {
        return is_array($value) && isset($value['__b64']) ? base64_decode($value['__b64']) : $value;
    }

    private function encode(mixed $value): mixed
    {
        return is_string($value) && ! mb_check_encoding($value, 'UTF-8') ? ['__b64' => base64_encode($value)] : $value;
    }

    private function encrypter(): Encrypter
    {
        $passphrase = (string) config('routewise.backup.passphrase');
        if (strlen($passphrase) < 16) {
            throw new RuntimeException('Set ROUTEWISE_BACKUP_PASSPHRASE to at least 16 characters before taking a backup.');
        }

        return new Encrypter(hash_pbkdf2('sha256', $passphrase, 'routewise-backup-v1', 100000, 32, true), 'AES-256-CBC');
    }
}
