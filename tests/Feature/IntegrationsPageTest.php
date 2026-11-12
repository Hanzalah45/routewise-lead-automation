<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Engage\EngageSettings;
use App\Services\Messaging\WhatsAppConnection;
use App\Services\Onboarding\WorkspaceFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The integrations page: honest states, a WhatsApp connect screen that never shows the token again, and admins-only changes. */
class IntegrationsPageTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private const TOKEN = 'EAAGm0PX4ZCpsBAJsecrettokenvalue1234567890';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function connect(array $override = [], ?User $as = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->post('/settings/integrations/whatsapp', $override + ['phone_number_id' => '109876543210987', 'token' => self::TOKEN, 'template' => 'first_reply', 'language' => 'en']);
    }

    public function test_every_card_states_what_it_really_is_and_nothing_claims_to_be_connected_before_it_is(): void
    {
        $page = $this->actingAs($this->admin)->get('/settings/integrations')->assertOk();
        $page->assertSee('Lead forms and webhooks')->assertSee('WhatsApp Business (Cloud API)')->assertSee('Zoom Phone')->assertSee('Customer replies by email')->assertSee('Calendars');
        $page->assertSee('Setup required')->assertSee('Not built')->assertDontSee('>Connected<', false);
        $page->assertSee('Nothing leaves this app')->assertSee('A Zoom Phone licence');
        $page->assertSee('does not deliver anything', false);   // the test mailer is "array"
    }

    public function test_connecting_whatsapp_stores_the_token_encrypted_and_never_shows_it_again(): void
    {
        $this->connect()->assertRedirect(route('integrations.index'));

        $this->assertTrue(WhatsAppConnection::isConnected());
        $this->assertSame(self::TOKEN, WhatsAppConnection::token());
        $this->assertNotSame(self::TOKEN, Setting::get('whatsapp.token'), 'stored encrypted');
        $this->assertStringNotContainsString(self::TOKEN, (string) Setting::get('whatsapp.token'));

        $page = $this->actingAs($this->admin)->get('/settings/integrations')->assertOk();
        $page->assertSee('Connected')->assertSee('Stored encrypted, never shown again');
        $this->assertStringNotContainsString(self::TOKEN, $page->getContent());
        $this->assertStringNotContainsString('109876543210987', $page->getContent(), 'the phone number ID is masked');
        $this->assertStringContainsString('0987', $page->getContent());
        $page->assertSee('Proven against Meta')->assertSee('never sent a message through a live number');

        $entry = AuditLog::where('action', 'integration.whatsapp_connected')->firstOrFail();
        $this->assertStringNotContainsString(self::TOKEN, json_encode($entry->meta));
        $this->assertStringNotContainsString(self::TOKEN, json_encode(session()->all()));
    }

    public function test_the_connect_form_validates_its_fields_and_keeps_the_token_out_of_the_old_input(): void
    {
        $this->connect(['phone_number_id' => '+1 415 555 0100'])->assertSessionHasErrors('phone_number_id');
        $this->connect(['token' => 'short'])->assertSessionHasErrors('token');
        $this->connect(['template' => 'Has Spaces!'])->assertSessionHasErrors('template');
        $this->connect(['language' => 'english'])->assertSessionHasErrors('language');
        $this->assertFalse(WhatsAppConnection::isConnected());

        $response = $this->connect(['phone_number_id' => 'abc']);
        $this->assertNull(session()->getOldInput('token'), 'a rejected form does not carry the token back into the page');
    }

    public function test_one_phone_number_belongs_to_one_workspace(): void
    {
        $this->connect()->assertRedirect();
        $other = $this->makeWorkspace('Other customer');
        $theirAdmin = $this->inWorkspace($other, fn () => User::factory()->admin()->create());

        $this->actingAs($theirAdmin)->post('/settings/integrations/whatsapp', ['phone_number_id' => '109876543210987', 'token' => self::TOKEN.'x'])
            ->assertSessionHasErrors(['phone_number_id' => 'That WhatsApp phone number is already connected to another workspace.']);
        $this->inWorkspace($other, fn () => $this->assertFalse(WhatsAppConnection::isConnected()));
    }

    public function test_disconnecting_clears_the_credentials_and_says_messages_are_only_recorded(): void
    {
        $this->connect();
        $this->actingAs($this->admin)->delete('/settings/integrations/whatsapp')->assertRedirect()->assertSessionHas('status', 'WhatsApp disconnected. Messages are recorded only, not sent.');

        $this->assertFalse(WhatsAppConnection::isConnected());
        $this->assertNull(WhatsAppConnection::token());
        $this->assertSame(1, AuditLog::where('action', 'integration.whatsapp_disconnected')->count());
        $this->actingAs($this->admin)->get('/settings/integrations')->assertSee('Setup required');
    }

    public function test_only_admins_and_owners_may_connect_or_disconnect_and_others_see_no_form(): void
    {
        foreach (['agent', 'viewer', 'manager'] as $role) {
            $user = User::factory()->{$role}()->create();
            $this->connect([], $user)->assertForbidden();
            $this->actingAs($user)->delete('/settings/integrations/whatsapp')->assertForbidden();
            $this->actingAs($user)->get('/settings/integrations')->assertOk()->assertDontSee('Save credentials')->assertSee('Only admins and owners connect integrations');
        }
        $this->assertFalse(WhatsAppConnection::isConnected());
    }

    public function test_a_new_workspace_sends_nothing_to_leads_until_an_admin_switches_it_on(): void
    {
        $this->assertTrue(app(EngageSettings::class)->autoReplyEnabled(), 'an existing workspace keeps the setting it had');

        $founder = User::factory()->create();
        $workspace = app(WorkspaceFactory::class)->create($founder, ['name' => 'Fresh Co', 'country' => 'US', 'timezone' => 'UTC']);
        $this->inWorkspace($workspace, function () {
            $this->assertFalse(app(EngageSettings::class)->autoReplyEnabled());
            $this->assertFalse(WhatsAppConnection::isConnected());
        });
    }

    public function test_a_lead_in_a_workspace_with_no_provider_gets_a_recorded_message_never_a_delivered_one(): void
    {
        config(['routewise.crm.driver' => 'native']);
        $this->seedScoring();
        $this->owner('Sam Ortega');
        $this->actingAs(User::factory()->agent()->create())->post('/leads', ['name' => 'Priya Nair', 'email' => 'priya@bright.example', 'phone' => '+971 4 555 0188', 'consent' => '1'])->assertRedirect();

        // a manual lead gets no automatic message at all; an intake lead gets one that is only "recorded"
        $this->assertSame(0, \App\Models\Message::count());
        $source = $this->source();
        $lead = app(\App\Services\Leads\LeadPipeline::class)->ingest($source, $this->goodLead(['email' => 'elena@nb.example', 'phone' => '+49 30 5550 1111']));
        $message = \App\Models\Message::where('lead_id', $lead->id)->firstOrFail();
        $this->assertSame('recorded', $message->status);
        $this->assertNotSame('sent', $message->status);
        $this->assertStringContainsString('sim_', (string) $message->external_id);
    }

    public function test_every_card_speaks_plainly_first_and_keeps_the_technical_words_below(): void
    {
        $page = $this->actingAs($this->admin)->get('/settings/integrations')->assertOk();

        foreach (['Your website form and other tools', 'WhatsApp', 'Email from Routewise', 'Customer replies by email', 'Alerts in Slack', 'Phone calls (Zoom Phone)', 'Calendars'] as $title) {
            $page->assertSee($title);
        }
        $page->assertSee('What you get:')->assertSee('Right now:')->assertSee('How to connect it')->assertSee('Technical details, for whoever sets this up')
            ->assertSee('Not connected yet')->assertSee('Not working yet')->assertSee('Most small businesses can skip this');
    }

    public function test_the_test_email_button_is_honest_when_email_is_not_connected_and_when_it_is(): void
    {
        $this->actingAs($this->admin)->get('/settings/integrations')->assertSee('Send me a test email');
        \Illuminate\Support\Facades\Mail::fake();

        config(['mail.default' => 'array']);
        $this->actingAs($this->admin)->post('/settings/integrations/email/test')->assertSessionHas('error');
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        config(['mail.default' => 'smtp']);
        $this->actingAs($this->admin)->post('/settings/integrations/email/test')->assertSessionHas('status');
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\NotificationEmail::class, fn ($m) => $m->hasTo($this->admin->email) && $m->subjectLine === 'Routewise test email');
        $this->assertSame(2, AuditLog::where('action', 'integration.email_tested')->count());
    }

    public function test_only_an_admin_can_send_the_test_email(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        foreach ([User::factory()->agent()->create(), User::factory()->viewer()->create()] as $user) {
            $this->actingAs($user)->post('/settings/integrations/email/test')->assertForbidden();
        }
        \Illuminate\Support\Facades\Mail::assertNothingSent();
    }
}
