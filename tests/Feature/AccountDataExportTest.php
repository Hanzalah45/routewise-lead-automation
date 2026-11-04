<?php

namespace Tests\Feature;

use App\Actions\Auth\TwoFactor;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** "Download my data": a person's own profile, memberships and security events, behind their password, with no secrets. */
class AccountDataExportTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->user = User::factory()->admin()->create(['password' => 'a-long-password-1']);
    }

    private function download(string $password = 'a-long-password-1')
    {
        return $this->actingAs($this->user)->post(route('account.export'), ['export_password' => $password]);
    }

    public function test_the_right_password_downloads_a_json_file_with_the_persons_own_data(): void
    {
        $response = $this->download();

        $response->assertOk()->assertDownload('my-routewise-data-'.now()->format('Y-m-d').'.json');
        $data = json_decode($response->streamedContent(), true);
        $this->assertSame($this->user->email, $data['profile']['email']);
        $this->assertSame($this->user->name, $data['profile']['name']);
        $this->assertNotEmpty($data['workspaces']);
        $this->assertContains($data['workspaces'][0]['role'], ['owner', 'admin']);
        $this->assertArrayHasKey('security_events', $data);
    }

    public function test_a_wrong_password_downloads_nothing(): void
    {
        $this->download('not-the-password')->assertSessionHasErrors('export_password');
        $this->assertFalse(AuditLog::withoutGlobalScopes()->where('action', 'account.data_exported')->exists());
    }

    public function test_it_needs_a_signed_in_person(): void
    {
        $this->post(route('account.export'), ['export_password' => 'a-long-password-1'])->assertRedirect(route('login'));
    }

    public function test_no_secret_is_ever_in_the_file(): void
    {
        $twoFactor = app(TwoFactor::class);
        $secret = $twoFactor->begin($this->user);
        $codes = $twoFactor->confirm($this->user->refresh(), Totp::code($secret, Totp::step()));

        $body = $this->download()->streamedContent();

        $this->assertStringNotContainsString($secret, $body);
        $this->assertStringNotContainsString($this->user->password, $body);
        $this->assertStringNotContainsString(hash('sha256', str_replace('-', '', $codes[0])), $body);
        $this->assertStringNotContainsString($codes[0], $body);
        $this->assertTrue(json_decode($body, true)['profile']['two_factor_enabled']);
        $this->assertSame(8, json_decode($body, true)['profile']['unused_recovery_codes']);
    }

    public function test_it_holds_only_this_persons_events_and_records_the_download(): void
    {
        $other = User::factory()->admin()->create();
        AuditLog::withoutGlobalScopes()->create(['user_id' => $other->id, 'action' => 'auth.login', 'ip' => '203.0.113.9', 'created_at' => now()]);
        AuditLog::withoutGlobalScopes()->create(['user_id' => $this->user->id, 'action' => 'auth.login', 'ip' => '198.51.100.4', 'created_at' => now()]);

        $body = $this->download()->streamedContent();

        $this->assertStringContainsString('198.51.100.4', $body);
        $this->assertStringNotContainsString('203.0.113.9', $body);
        $this->assertTrue(AuditLog::withoutGlobalScopes()->where('action', 'account.data_exported')->where('user_id', $this->user->id)->exists());
    }

    public function test_the_page_offers_the_download(): void
    {
        $this->actingAs($this->user)->get(route('security.show'))->assertOk()->assertSee('Download my data');
    }
}
