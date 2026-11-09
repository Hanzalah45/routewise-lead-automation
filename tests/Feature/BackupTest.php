<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Services\Backup\BackupArchive;
use App\Services\Backup\RestoreCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** An encrypted backup that provably restores into a throw-away database, with every customer's rows still belonging to their own workspace. */
class BackupTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rwbackup-'.bin2hex(random_bytes(4));
        config(['routewise.backup.passphrase' => 'a-long-test-passphrase-123', 'routewise.backup.path' => $this->dir]);

        // Two customers with data of their own.
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->webhook($this->source(), $this->goodLead())->assertCreated();
        $other = $this->makeWorkspace('Customer B');
        $user = User::factory()->create(['name' => 'Bee Admin']);
        $other->addMember($user, 'admin');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_it_refuses_to_run_without_a_real_passphrase(): void
    {
        config(['routewise.backup.passphrase' => 'short']);

        $this->artisan('routewise:backup')->expectsOutputToContain('at least 16 characters')->assertFailed();
        $this->assertDirectoryDoesNotExist($this->dir);
    }

    public function test_the_file_is_encrypted_and_only_opens_with_the_right_passphrase(): void
    {
        [$path] = app(BackupArchive::class)->create($this->dir);

        $raw = file_get_contents($path);
        $this->assertStringNotContainsString('Sam Ortega', $raw);
        $this->assertStringNotContainsString('Bee Admin', $raw);
        $this->assertStringNotContainsString('SQLite', $raw);

        $this->assertArrayHasKey('leads', app(BackupArchive::class)->read($path)['data']);

        config(['routewise.backup.passphrase' => 'a-different-passphrase-999']);
        $this->expectExceptionMessage('Wrong passphrase');
        app(BackupArchive::class)->read($path);
    }

    public function test_a_damaged_file_is_refused(): void
    {
        [$path] = app(BackupArchive::class)->create($this->dir);
        $bytes = file_get_contents($path);
        file_put_contents($path, substr($bytes, 0, -20).'AAAAAAAAAAAAAAAAAAAA');

        $this->expectException(\RuntimeException::class);
        app(BackupArchive::class)->read($path);
    }

    public function test_sessions_cache_and_the_queue_are_left_out(): void
    {
        $tables = array_keys(app(BackupArchive::class)->read(app(BackupArchive::class)->create($this->dir)[0])['data']);

        foreach (['sessions', 'cache', 'jobs', 'failed_jobs'] as $skipped) {
            $this->assertNotContains($skipped, $tables);
        }
        $this->assertContains('leads', $tables);
        $this->assertContains('workspaces', $tables);
    }

    public function test_the_restore_drill_passes_and_the_app_sees_each_workspaces_own_leads(): void
    {
        [$path] = app(BackupArchive::class)->create($this->dir);
        $liveLeads = Lead::count();

        $results = app(RestoreCheck::class)->run($path);

        $failed = array_values(array_filter($results, fn ($r) => ! $r['ok']));
        $this->assertSame([], $failed, json_encode($failed));
        $this->assertGreaterThanOrEqual(7, count($results));
        $this->assertSame($liveLeads, Lead::count(), 'the live database must not change');
    }

    public function test_the_restore_drill_catches_a_backup_whose_counts_do_not_match(): void
    {
        $archive = app(BackupArchive::class);
        $backup = $archive->read($archive->create($this->dir)[0]);
        $manifest = $backup['manifest'];
        $manifest['counts']['leads'] += 5;
        $bad = $this->dir.DIRECTORY_SEPARATOR.'bad.rwbak';
        $archive->write($bad, $manifest, $backup['data_json']);

        $results = app(RestoreCheck::class)->run($bad);

        $row = collect($results)->firstWhere('check', 'Row counts match the backup');
        $this->assertFalse($row['ok']);
        $this->assertStringContainsString('leads', $row['detail']);
    }

    public function test_the_restore_drill_catches_rows_that_point_at_a_missing_workspace(): void
    {
        $archive = app(BackupArchive::class);
        $backup = $archive->read($archive->create($this->dir)[0]);
        $data = $backup['data'];
        $columns = $data['leads']['columns'];
        $row = $data['leads']['rows'][0];
        $row[array_search('workspace_id', $columns, true)] = 987654;
        $row[array_search('id', $columns, true)] = 99999;
        $row[array_search('uuid', $columns, true)] = '00000000-0000-4000-8000-000000000000';
        $data['leads']['rows'][] = $row;
        $dataJson = json_encode($data);
        $manifest = $backup['manifest'];
        $manifest['sha256'] = hash('sha256', $dataJson);
        $manifest['counts']['leads']++;
        $bad = $this->dir.DIRECTORY_SEPARATOR.'orphan.rwbak';
        $archive->write($bad, $manifest, $dataJson);

        $results = app(RestoreCheck::class)->run($bad);

        $row = collect($results)->firstWhere('check', 'Every customer row belongs to a workspace that exists');
        $this->assertFalse($row['ok']);
        $this->assertStringContainsString('leads', $row['detail']);
    }

    public function test_old_backups_are_pruned_to_the_newest_few(): void
    {
        File::ensureDirectoryExists($this->dir);
        foreach (['20260101-000001', '20260102-000001', '20260103-000001', '20260104-000001'] as $stamp) {
            file_put_contents($this->dir.DIRECTORY_SEPARATOR."routewise-{$stamp}.rwbak", 'x');
        }

        $deleted = app(BackupArchive::class)->prune($this->dir, 2);

        $this->assertSame(2, $deleted);
        $this->assertFileExists($this->dir.DIRECTORY_SEPARATOR.'routewise-20260104-000001.rwbak');
        $this->assertFileDoesNotExist($this->dir.DIRECTORY_SEPARATOR.'routewise-20260101-000001.rwbak');
    }

    public function test_the_commands_write_and_verify_a_backup(): void
    {
        $this->artisan('routewise:backup')->expectsOutputToContain('Backup written')->assertSuccessful();
        $this->artisan('routewise:backup-verify')->expectsOutputToContain('RESTORE CHECK PASSED')->assertSuccessful();
    }
}
