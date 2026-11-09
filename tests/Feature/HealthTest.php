<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Services\Backup\BackupArchive;
use App\Services\Health\HealthCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The operator's health check: what is wrong, never whose data. */
class HealthTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private const TOKEN = 'a-health-token-of-at-least-24-chars';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        config(['routewise.health.token' => self::TOKEN, 'routewise.health.min_free_disk_percent' => 0]);   // the machine running the tests may be short of disk
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rwhealth-'.bin2hex(random_bytes(4));
        config(['routewise.backup.path' => $this->dir]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function health(?string $token = self::TOKEN)
    {
        return $this->getJson('/api/v1/health', $token === null ? [] : ['Authorization' => 'Bearer '.$token]);
    }

    public function test_the_endpoint_does_not_exist_until_a_token_is_configured(): void
    {
        config(['routewise.health.token' => null]);
        $this->health(self::TOKEN)->assertNotFound();

        config(['routewise.health.token' => 'too-short']);
        $this->health('too-short')->assertNotFound();
    }

    public function test_the_wrong_or_missing_token_is_refused(): void
    {
        $this->health('not-the-token-not-the-token-1')->assertUnauthorized();
        $this->health(null)->assertUnauthorized();
    }

    public function test_a_healthy_system_says_ok_with_no_customer_data_in_the_answer(): void
    {
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->webhook($this->source(), $this->goodLead(['first_name' => 'Marlene', 'last_name' => 'Hartwig', 'email' => 'marlene.hartwig@example.test']))->assertCreated();
        HealthCheck::beat();

        $response = $this->health()->assertOk();

        $this->assertTrue($response->json('checks.database.ok'));
        $this->assertTrue($response->json('checks.scheduler.ok'));
        $this->assertTrue($response->json('checks.migrations.ok'));
        $this->assertSame(0, $response->json('checks.migrations.pending'));
        $this->assertNotNull($response->json('checks.last_seen.lead_webhook'));
        $body = $response->getContent();
        foreach (['Marlene', 'Hartwig', 'marlene.hartwig', 'Sam Ortega'] as $private) {
            $this->assertStringNotContainsString($private, $body);
        }
        $response->assertHeader('Cache-Control');
    }

    public function test_no_scheduler_heartbeat_or_an_old_one_is_degraded(): void
    {
        $none = $this->health()->assertOk();
        $this->assertFalse($none->json('checks.scheduler.ok'));
        $this->assertSame('degraded', $none->json('status'));

        Cache::put(HealthCheck::HEARTBEAT_KEY, now()->subMinutes(10)->timestamp, 3600);
        $old = $this->health()->assertOk();
        $this->assertFalse($old->json('checks.scheduler.ok'));
        $this->assertGreaterThan(300, $old->json('checks.scheduler.age_seconds'));

        HealthCheck::beat();
        $this->assertTrue($this->health()->json('checks.scheduler.ok'));
    }

    public function test_a_queue_backlog_or_many_failed_jobs_is_degraded(): void
    {
        config(['queue.default' => 'database']);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(20)->timestamp, 'created_at' => now()->subMinutes(20)->timestamp]);

        $response = $this->health()->assertOk();

        $this->assertFalse($response->json('checks.queue.ok'));
        $this->assertSame(1, $response->json('checks.queue.waiting'));
        $this->assertGreaterThan(600, $response->json('checks.queue.oldest_age_seconds'));
    }

    public function test_a_nearly_full_disk_is_degraded(): void
    {
        config(['routewise.health.min_free_disk_percent' => 101]);

        $response = $this->health()->assertOk();

        $this->assertFalse($response->json('checks.disk.ok'));
        $this->assertSame('degraded', $response->json('status'));
    }

    public function test_backups_are_judged_only_once_a_passphrase_is_set_and_must_be_recent(): void
    {
        $off = $this->health()->json('checks.backup');
        $this->assertTrue($off['ok']);
        $this->assertFalse($off['configured']);

        config(['routewise.backup.passphrase' => 'a-long-test-passphrase-123']);
        $this->assertFalse($this->health()->json('checks.backup.ok'), 'a passphrase but no backup is a problem');

        [$path] = app(BackupArchive::class)->create($this->dir);
        $this->assertTrue($this->health()->json('checks.backup.ok'));

        touch($path, now()->subHours(40)->timestamp);
        $stale = $this->health()->json('checks.backup');
        $this->assertFalse($stale['ok']);
        $this->assertGreaterThanOrEqual(36, $stale['newest_age_hours']);
    }

    public function test_the_health_command_reports_each_problem_and_alerts_at_most_once(): void
    {
        config(['mail.default' => 'array', 'routewise.health.alert_email' => 'ops@example.test']);

        $this->artisan('routewise:health --alert')->expectsOutputToContain('FAIL scheduler')->assertFailed();
        $this->artisan('routewise:health --alert')->assertFailed();

        $this->assertSame(1, app('mailer')->getSymfonyTransport()->messages()->count(), 'one email, not one per run');
    }

    public function test_the_command_is_quiet_and_passes_when_everything_is_fine(): void
    {
        HealthCheck::beat();

        $this->artisan('routewise:health')->expectsOutputToContain('Overall: ')->assertSuccessful();
    }

    public function test_the_scheduler_runs_the_heartbeat_the_health_check_and_the_backups(): void
    {
        Artisan::call('schedule:list');
        $out = Artisan::output();

        foreach (['routewise:health', 'routewise:backup', 'routewise:backup-verify'] as $command) {
            $this->assertStringContainsString($command, $out);
        }
        $this->assertSame(0, Lead::count());
    }
}
