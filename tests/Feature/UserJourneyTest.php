<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Webhooks\SignatureVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The whole first day of a brand-new customer, in the order a person lives it, through the same requests the browser makes:
 * see the website, sign up, confirm the email, set up the workspace, connect a lead source, receive a real lead, answer it,
 * be told about it, invite a colleague, give them a role of their own, look at the plan, take the data out, and come back later.
 * If any step stops working for a new person, this test stops here, and says which step.
 */
class UserJourneyTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-pass-123';

    public function test_a_new_customer_can_go_from_the_website_to_answering_their_first_lead(): void
    {
        // 1. A visitor reads the website and finds the way in.
        $this->get('/')->assertOk()->assertSee('Start free trial');
        $this->get('/pricing')->assertOk();
        $this->get('/terms')->assertOk();
        $this->get('/privacy')->assertOk();
        $this->get('/register')->assertOk()->assertSee('Create your account')->assertSee('14-day free trial');

        // 2. Signing up: a clear message for each mistake, then the real thing.
        $this->post('/register', [])->assertSessionHasErrors(['name', 'email', 'password', 'terms']);
        $this->post('/register', ['name' => 'Emma Scott', 'email' => 'not-an-email', 'password' => 'short', 'password_confirmation' => 'short', 'terms' => '1'])->assertSessionHasErrors(['email', 'password']);
        $this->post('/register', ['name' => 'Emma Scott', 'email' => 'emma@clinic.example', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'terms' => '1'])
            ->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'emma@clinic.example')->firstOrFail();

        // 3. Nothing works until the email is confirmed; the link in the email does it.
        $this->get('/today')->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('Check your email');
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))->assertRedirect();
        $this->assertNotNull($user->fresh()->email_verified_at);

        // 4. Setting up the workspace, with the practice leads to explore.
        $this->get('/today')->assertRedirect(route('onboarding.create'));
        $this->get('/onboarding')->assertOk()->assertSee('Set up your workspace');
        $this->post('/onboarding', [])->assertSessionHasErrors(['name', 'country', 'timezone', 'business_type']);
        $this->post('/onboarding', ['name' => 'Anderson Dental Care', 'country' => 'PK', 'timezone' => 'Asia/Karachi', 'business_type' => 'healthcare', 'team_size' => '2-5', 'primary_use_case' => 'lead_routing', 'sample_data' => '1'])
            ->assertRedirect();
        $workspace = Workspace::where('name', 'Anderson Dental Care')->firstOrFail();
        $this->assertSame('trial', $workspace->plan);

        // 5. The first screen: practice leads are labelled as such, and she is already set up as an owner, the backup owner and the manager address.
        $today = $this->get('/today')->assertOk();
        $today->assertSee('You are looking at practice leads')->assertSee('Emma')->assertSee('Free trial');
        $this->assertSame('emma@clinic.example', $this->inWorkspace($workspace, fn () => app(\App\Services\Engage\EngageSettings::class)->managerEmail()));
        $me = $this->inWorkspace($workspace, fn () => Owner::where('user_id', $user->id)->firstOrFail());
        $this->assertSame((string) $me->id, $this->inWorkspace($workspace, fn () => \App\Models\Setting::get('routing.fallback_owner_id')));

        // 6. She removes the practice leads and starts clean.
        $this->delete('/workspace/sample-data')->assertSessionHas('status');
        $this->get('/today')->assertOk()->assertDontSee('You are looking at practice leads');
        $this->assertSame(0, $this->inWorkspace($workspace, fn () => Lead::count()));

        // 7. Connecting a lead source: the page speaks plainly, then makes an address and a secret that is shown once.
        $this->get('/sources')->assertOk()->assertSee('How do I get my leads in?')->assertSee('Start here:')->assertDontSee('Note to send to your web developer');
        $this->post('/sources', ['name' => 'Website enquiry form'])->assertRedirect(route('sources.index'))->assertSessionHas('revealed');
        $secret = collect(session('revealed'))->first();
        $source = $this->inWorkspace($workspace, fn () => LeadSource::where('name', 'Website enquiry form')->firstOrFail());
        $this->assertStringStartsWith('whsec_', $secret);
        $this->get('/sources')->assertOk()->assertSee('Note to send to your web developer')->assertDontSee('Start here:')->assertSee("/api/v1/webhooks/{$source->slug}", false);

        // 8. A real enquiry arrives from her website. A wrong signature is refused; the right one is accepted.
        $body = json_encode(['name' => 'David Collins', 'email' => 'johnson@example.test', 'phone' => '+92 300 1234567', 'message' => 'I need a root canal this week, how much is it?', 'consent' => true, 'external_id' => 'form-1001']);
        $this->call('POST', "/api/v1/webhooks/{$source->slug}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_ROUTEWISE_SIGNATURE' => 't='.time().',v1=wrong'], $body)->assertStatus(401);
        $signature = app(SignatureVerifier::class)->sign($secret, $body);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_ROUTEWISE_SIGNATURE' => $signature];
        $this->call('POST', "/api/v1/webhooks/{$source->slug}", [], [], [], $headers, $body)->assertCreated();
        $this->call('POST', "/api/v1/webhooks/{$source->slug}", [], [], [], $headers, $body)->assertOk();   // the same form sent twice makes one lead
        $lead = $this->inWorkspace($workspace, fn () => Lead::where('email', 'johnson@example.test')->firstOrFail());
        $this->assertSame(1, $this->inWorkspace($workspace, fn () => Lead::count()));

        // 9. The lead has an owner (her), a clock, and she was told by email in the Outbox.
        $this->assertSame($me->id, $lead->owner_id, 'a lead no rule fits goes to the person who signed up');
        $this->assertNotNull($lead->first_response_due_at);
        $alert = $this->inWorkspace($workspace, fn () => OutboxMessage::where('recipient', 'emma@clinic.example')->where('subject', 'like', '%David Collins%')->first());
        $this->assertNotNull($alert, 'the owner of a new lead is told');

        // 10. Today shows it, the lead page opens, and she answers it.
        $this->get('/today')->assertOk()->assertSee('David Collins')->assertSee('1 lead need')->assertSee('href="'.route('leads.focus', $lead->uuid).'"', false)->assertDontSee('You are looking at practice leads');
        $this->get("/leads/{$lead->uuid}/focus")->assertOk()->assertSee('David Collins')->assertSee('Call now');
        $this->post("/leads/{$lead->uuid}/contacted", ['channel' => 'call', 'note' => 'Booked Friday 10am'])->assertSessionHas('status');
        $this->get("/leads/{$lead->uuid}/focus")->assertOk()->assertSee('David was answered')->assertSee('ago')->assertDontSee('before.')->assertSee('Booked Friday 10am');
        $this->post("/leads/{$lead->uuid}/note", ['body' => 'Allergic to penicillin'])->assertSessionHasNoErrors();
        $this->get("/leads/{$lead->uuid}/focus")->assertSee('Allergic to penicillin');
        $this->get('/today')->assertOk()->assertSee('Nothing is waiting');
        $this->get('/leads/list')->assertOk()->assertSee('David Collins');

        // 11. She plans a follow-up, and it shows on her list.
        $this->post("/leads/{$lead->uuid}/follow-ups", ['kind' => 'call', 'due_at' => now()->addDay()->format('Y-m-d\TH:i'), 'note' => 'Confirm the visit'])->assertSessionHas('status');
        $this->get('/follow-ups')->assertOk()->assertSee('Confirm the visit');

        // 12. She decides who is told when a lead arrives, and saves it.
        $this->get('/alerts')->assertOk()->assertSee('A new lead arrives');
        $this->put('/alerts', ['reassign' => '1',
            'arrived' => ['assignee' => '1', 'manager' => '1', 'slack' => 'off'],
            'missed_first' => ['assignee' => '1', 'manager' => '1', 'slack' => 'off'],
            'missed_second' => ['manager' => '1', 'slack' => 'off'],
        ])->assertSessionHas('status');

        // 13. She invites a colleague. No email service is connected, so she is given the link to pass on herself.
        $this->from('/team')->followingRedirects()->post('/team/invitations', ['email' => 'dr.amit@clinic.example', 'role' => 'member'])->assertOk()->assertSee('/invitations/');
        $this->get('/team')->assertOk()->assertSee('dr.amit@clinic.example')->assertSee('Pending');

        // 14. She makes a role of her own, and the plan she is on (the trial) lets her.
        $this->post('/settings/roles', ['name' => 'Front desk', 'base_role' => 'member', 'scope' => 'own', 'can_reassign' => '1'])->assertSessionHas('status');
        $this->get('/settings/roles')->assertOk()->assertSee('Front desk');

        // 15. She looks at the plan, with monthly and yearly prices, and what each plan includes.
        $this->get('/billing')->assertOk()->assertSee('Free trial')->assertSee('$49')->assertSee('Custom roles');
        $this->get('/billing?billing=year')->assertOk()->assertSee('$490')->assertSee('2 months free');

        // 16. She can take her leads out as a file, and reach every settings page without an error.
        $this->get('/leads/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        foreach (['/settings', '/owners', '/response-sla', '/assignment', '/scoring', '/pipeline', '/settings/integrations', '/workspace', '/account/security', '/outbox', '/deliveries', '/inbox/conversations', '/calls', '/deals/board', '/contacts', '/companies', '/dashboard', '/audit-log', '/meetings', '/reports/sources'] as $url) {
            $this->get($url)->assertOk();
        }

        // 17. Everything she did is on the record.
        foreach (['workspace.created', 'role.created', 'alerts.updated', 'member.invited'] as $action) {
            $this->assertTrue(AuditLog::withoutGlobalScopes()->where('action', $action)->exists(), "the audit log is missing {$action}");
        }

        // 18. She signs out, cannot reach the app, and signs back in the next day.
        $this->post('/logout')->assertRedirect();
        $this->get('/today')->assertRedirect(route('login'));
        $this->post('/login', ['email' => 'emma@clinic.example', 'password' => 'wrong-password'])->assertSessionHasErrors();
        $this->post('/login', ['email' => 'emma@clinic.example', 'password' => self::PASSWORD])->assertRedirect();
        $this->get('/today')->assertOk()->assertSee('Good');
    }

    private function inWorkspace(Workspace $workspace, callable $callback): mixed
    {
        return app(\App\Support\CurrentWorkspace::class)->runAs($workspace, $callback);
    }
}
