<?php

namespace App\Services\Backup;

use App\Models\Contact;
use App\Models\Lead;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The restore drill: opens a backup, rebuilds it into a throw-away SQLite database made by the current migrations, and checks what a person
 * would check by hand. The live database is never written. A backup that cannot be restored is not a backup, so this is the proof.
 */
class RestoreCheck
{
    private const CONNECTION = 'restore_check';

    public function __construct(private readonly BackupArchive $archive) {}

    /** @return list<array{check:string,ok:bool,detail:string}> */
    public function run(string $file): array
    {
        $results = [];
        $add = function (string $check, bool $ok, string $detail = '') use (&$results) {
            $results[] = ['check' => $check, 'ok' => $ok, 'detail' => $detail];
        };

        try {
            $backup = $this->archive->read($file);
        } catch (Throwable $e) {
            $add('Open and decrypt the file', false, $e->getMessage());

            return $results;
        }
        $manifest = $backup['manifest'];
        $add('Open, decrypt and verify the checksum', true, 'taken '.($manifest['created_at'] ?? 'unknown').', '.array_sum($manifest['counts'] ?? []).' rows in '.count($manifest['counts'] ?? []).' tables');

        $tmp = tempnam(sys_get_temp_dir(), 'rwrestore');
        $previous = DB::getDefaultConnection();
        try {
            config(['database.connections.'.self::CONNECTION => ['driver' => 'sqlite', 'database' => $tmp, 'prefix' => '', 'foreign_key_constraints' => false]]);
            DB::purge(self::CONNECTION);
            $code = Artisan::call('migrate', ['--database' => self::CONNECTION, '--force' => true]);
            $add('Build an empty database from the current migrations', $code === 0, $code === 0 ? 'ok' : trim(Artisan::output()));
            if ($code !== 0) {
                return $results;
            }

            $problems = $this->import($backup['data']);
            $add('Load every table into it', $problems === [], $problems === [] ? 'ok' : implode('; ', $problems));

            $restored = DB::connection(self::CONNECTION);
            $integrity = $restored->select('PRAGMA integrity_check');
            $add('Database integrity check', ($integrity[0]->integrity_check ?? '') === 'ok', (string) ($integrity[0]->integrity_check ?? 'no answer'));

            $wrong = [];
            foreach ($manifest['counts'] as $table => $count) {
                if ($table === 'migrations') {
                    continue;
                }
                $got = $restored->table($table)->count();
                if ($got !== (int) $count) {
                    $wrong[] = "{$table}: backup {$count}, restored {$got}";
                }
            }
            $add('Row counts match the backup', $wrong === [], $wrong === [] ? 'every table matches' : implode('; ', $wrong));

            $orphans = [];
            foreach ($manifest['by_workspace'] as $table => $unused) {
                $n = $restored->table($table)->whereNotNull('workspace_id')->whereNotIn('workspace_id', fn ($q) => $q->select('id')->from('workspaces'))->count();
                if ($n > 0) {
                    $orphans[] = "{$table}: {$n} row(s) point at a workspace that does not exist";
                }
            }
            $add('Every customer row belongs to a workspace that exists', $orphans === [], $orphans === [] ? 'no orphans' : implode('; ', $orphans));

            DB::setDefaultConnection(self::CONNECTION);
            $mismatch = [];
            foreach ($restored->table('workspaces')->pluck('id') as $id) {
                $seen = app(CurrentWorkspace::class)->runAs((int) $id, fn () => ['leads' => Lead::count(), 'contacts' => Contact::count()]);
                foreach ($seen as $table => $n) {
                    $expected = (int) ($manifest['by_workspace'][$table][$id] ?? 0);
                    if ($n !== $expected) {
                        $mismatch[] = "workspace {$id} {$table}: app sees {$n}, backup has {$expected}";
                    }
                }
            }
            DB::setDefaultConnection($previous);
            $add('The app reads each workspace\'s own leads and contacts from the restored copy', $mismatch === [], $mismatch === [] ? 'matches per workspace' : implode('; ', $mismatch));

            $code = (int) $restored->table('migrations')->count();
            $add('Schema version (information)', true, "backup had {$manifest['migrations']} migrations, current code has {$code}");
        } catch (Throwable $e) {
            $add('Restore drill', false, $e->getMessage());
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge(self::CONNECTION);
            @unlink($tmp);
        }

        return $results;
    }

    /** @param  array<string,array{columns:list<string>,rows:list<list<mixed>>}>  $data  @return list<string> problems */
    private function import(array $data): array
    {
        $problems = [];
        $db = DB::connection(self::CONNECTION);
        foreach ($data as $table => $set) {
            if ($table === 'migrations') {
                continue;
            }
            if (! Schema::connection(self::CONNECTION)->hasTable($table)) {
                $problems[] = "{$table} is in the backup but not in the current schema";

                continue;
            }
            $known = Schema::connection(self::CONNECTION)->getColumnListing($table);
            $extra = array_diff($set['columns'], $known);
            if ($extra !== []) {
                $problems[] = "{$table} has columns the current code does not know: ".implode(', ', $extra);

                continue;
            }
            $db->table($table)->delete();   // rows the migrations seeded are replaced by the backup's
            $size = max(1, min(200, intdiv(30000, max(1, count($set['columns'])))));
            foreach (array_chunk($set['rows'], $size) as $chunk) {
                $db->table($table)->insert(array_map(fn ($row) => array_combine($set['columns'], array_map(fn ($v) => $this->archive->decodeValue($v), $row)), $chunk));
            }
        }

        return $problems;
    }
}
