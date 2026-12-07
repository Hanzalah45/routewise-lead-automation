<?php

namespace Tests\Feature;

use App\Actions\Leads\SendLeadEmail;
use App\Mail\LeadEmail;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Ai\LeadQualifier;
use App\Services\Ai\OpenAiQualification;
use App\Services\Ai\RuleQualification;
use App\Services\Connectors\SafeUrl;
use App\Services\Integrations\AiConnection;
use App\Services\Integrations\MetaApp;
use App\Services\Integrations\WorkspaceMail;
use App\Services\Messaging\WhatsAppConnection;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** A company connects its own Meta app, email account and AI key, and nothing of one company's reaches another. */
class OwnAccountsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->admin = User::factory()->admin()->create();
        SafeUrl::$resolver = fn (string $host) => str_contains($host, 'internal') ? ['10.0.0.5'] : ['93.184.216.34'];
    }

    protected function tearDown(): void
    {
        SafeUrl::$resolver = null;
        parent::tearDown();
    }

    private function mail(array $o = [])
    {
        return $this->actingAs($this->admin)->post('/settings/integrations/mail', $o + [
            'host' => 'smtp.brightco.example', 'port' => 587, 'username' => 'hello@brightco.example', 'password' => 'app-password-123',
            'from_address' => 'hello@brightco.example', 'from_name' => 'Bright Co',
        ]);
    }

    public function test_a_companys_email_account_is_stored_encrypted_and_used_for_its_leads(): void
    {
        config(['mail.default' => 'log']);   // the platform itself cannot deliver
        $this->assertFalse(SendLeadEmail::delivers());
        $this->mail()->assertSessionHasNoErrors();

        $this->assertTrue(WorkspaceMail::configured());
        $this->assertNotSame('app-password-123', Setting::where('key', 'mail.password')->value('value'));
        $this->get('/settings/integrations')->assertOk()->assertSee('Your own email account is saved')->assertDontSee('app-password-123');
        $this->assertTrue(SendLeadEmail::delivers());
        $this->assertFalse(WorkspaceMail::platformDelivers(), 'invitations still depend on the platform alone');

        Mail::fake();
        $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $this->source()->id, 'first_name' => 'Nia', 'email' => 'nia@cole.example', 'email_normalized' => 'nia@cole.example',
            'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now(), 'sla_status' => 'pending', 'first_response_due_at' => now()->addHour()]);
        app(SendLeadEmail::class)->handle($lead, 'Hello', 'Thanks for writing.', $this->admin);

        Mail::assertSent(LeadEmail::class, fn (LeadEmail $m) => $m->envelope()->from->address === 'hello@brightco.example');
        $this->assertSame('sent', Message::latest('id')->first()->status);
    }

    public function test_an_email_server_inside_a_private_network_is_refused_and_the_password_must_be_typed_again_for_a_new_server(): void
    {
        $this->mail(['host' => 'mail.internal.example'])->assertSessionHasErrors('host');
        $this->mail(['port' => 25])->assertSessionHasErrors('port');
        $this->mail(['host' => '127.0.0.1'])->assertSessionHasErrors('host');
        $this->assertFalse(WorkspaceMail::configured());

        $this->mail()->assertSessionHasNoErrors();
        $this->mail(['password' => ''])->assertSessionHasNoErrors();                                          // same server: keep it
        $this->mail(['password' => '', 'host' => 'smtp.elsewhere.example'])->assertSessionHasErrors('password');  // never send it somewhere new
        $this->assertSame('smtp.brightco.example', Setting::get('mail.host'));
    }

    public function test_only_an_admin_may_connect_own_accounts(): void
    {
        $this->actingAs(User::factory()->agent()->create())->post('/settings/integrations/mail', [])->assertForbidden();
        $this->post('/settings/integrations/ai', [])->assertForbidden();
        $this->post('/settings/integrations/meta-app', [])->assertForbidden();
    }

    public function test_a_companys_own_meta_app_delivers_into_that_company_only(): void
    {
        $this->actingAs($this->admin)->post('/settings/integrations/meta-app', ['app_secret' => 'abcdef0123456789abcdef'])->assertSessionHasNoErrors();
        $key = MetaApp::key();
        $verify = MetaApp::verifyToken();
        $this->get('/settings/integrations')->assertSee(route('meta.own.whatsapp', $key))->assertSee($verify)->assertDontSee('abcdef0123456789abcdef');
        WhatsAppConnection::save('111111', str_repeat('t', 30));

        // Another company with its own number.
        $other = Workspace::forceCreate(['name' => 'Other Co', 'slug' => 'other-co', 'country' => 'GB', 'timezone' => 'UTC', 'status' => 'active', 'plan' => 'growth']);
        app(CurrentWorkspace::class)->runAs($other, fn () => WhatsAppConnection::save('222222', str_repeat('u', 30)));

        $this->get("/api/v1/meta/app/{$key}/whatsapp?hub_mode=subscribe&hub_verify_token={$verify}&hub_challenge=42")->assertOk()->assertSee('42');
        $this->get("/api/v1/meta/app/{$key}/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=42")->assertForbidden();
        $this->get('/api/v1/meta/app/'.str_repeat('a', 32).'/whatsapp')->assertNotFound();

        $send = function (string $numberId, string $secret) use ($key) {
            $body = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => $numberId], 'messages' => [['id' => 'wamid.'.$numberId, 'from' => '447700900123', 'text' => ['body' => 'Hi']]]]]]]]]);

            return $this->call('POST', "/api/v1/meta/app/{$key}/whatsapp", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret)], $body);
        };
        $send('111111', 'not-the-secret')->assertStatus(401);
        $send('111111', 'abcdef0123456789abcdef')->assertOk();
        // Signed correctly by this company's app, but naming the other company's number: nothing is stored there.
        $send('222222', 'abcdef0123456789abcdef')->assertOk()->assertJsonPath('stored', 0);

        $this->actingAs($this->admin)->delete('/settings/integrations/meta-app')->assertSessionHas('status');
        $send('111111', 'abcdef0123456789abcdef')->assertNotFound();
    }

    public function test_a_companys_own_ai_key_is_used_checked_and_never_shown(): void
    {
        config(['routewise.ai.driver' => 'rules']);
        $this->assertInstanceOf(RuleQualification::class, app(LeadQualifier::class)->provider());

        $this->actingAs($this->admin)->post('/settings/integrations/ai', ['provider' => 'openai', 'key' => 'sk-test-abcdefghijklmnopqrstuv'])->assertSessionHasErrors('agree');
        $this->post('/settings/integrations/ai', ['provider' => 'openai', 'key' => 'sk-test-abcdefghijklmnopqrstuv', 'agree' => 1])->assertSessionHasNoErrors();

        $this->assertSame('openai', AiConnection::resolve()['driver']);
        $this->assertInstanceOf(OpenAiQualification::class, app(LeadQualifier::class)->provider());
        $this->get('/settings/integrations')->assertDontSee('sk-test-abcdefghijklmnopqrstuv');

        Http::fake(['*/models' => Http::sequence()->push(['data' => []])->push(['error' => 'bad'], 401)]);
        $this->post('/settings/integrations/ai/check')->assertSessionHas('status');
        $this->post('/settings/integrations/ai/check')->assertSessionHas('error');

        config(['routewise.public_demo' => true]);
        $this->assertNull(AiConnection::resolve());
    }

    public function test_check_with_meta_names_the_number_or_says_why_not(): void
    {
        $this->actingAs($this->admin)->post('/settings/integrations/whatsapp/check')->assertNotFound();
        WhatsAppConnection::save('111111', str_repeat('t', 30));
        Http::fake(['*' => Http::sequence()->push(['display_phone_number' => '+44 7700 900123', 'verified_name' => 'Bright Co'])->push([], 401)]);

        $this->post('/settings/integrations/whatsapp/check')->assertSessionHas('status', fn (string $m) => str_contains($m, '+44 7700 900123'));
        $this->post('/settings/integrations/whatsapp/check')->assertSessionHas('error');
    }
}
