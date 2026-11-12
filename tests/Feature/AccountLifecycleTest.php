<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Onboarding\SampleData;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** Signup, email verification, password reset, onboarding and the free trial. */
class AccountLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function signup(array $override = [])
    {
        return $this->post('/register', $override + [
            'name' => 'Ana Customer', 'email' => 'Ana@Customer.example', 'password' => 'a-strong-pass-123', 'password_confirmation' => 'a-strong-pass-123', 'terms' => '1',
        ]);
    }

    private function workspaceInput(array $override = []): array
    {
        return $override + ['name' => 'Customer Co', 'country' => 'PK', 'timezone' => 'Asia/Karachi', 'business_type' => 'agency', 'team_size' => '2-5', 'primary_use_case' => 'lead_routing'];
    }

    public function test_signup_creates_an_unverified_account_and_sends_a_verification_email(): void
    {
        Notification::fake();

        $this->signup()->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'ana@customer.example')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(Hash::check('a-strong-pass-123', $user->password));
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_signup_validates_and_refuses_weak_passwords_duplicates_and_missing_terms(): void
    {
        User::factory()->create(['email' => 'taken@customer.example']);

        $this->signup(['email' => 'taken@customer.example'])->assertSessionHasErrors('email');
        $this->signup(['password' => 'short1', 'password_confirmation' => 'short1'])->assertSessionHasErrors('password');
        $this->signup(['password' => 'onlyletterslong', 'password_confirmation' => 'onlyletterslong'])->assertSessionHasErrors('password');
        $this->signup(['terms' => null])->assertSessionHasErrors('terms');
        $this->assertSame(1, User::count());
    }

    public function test_signup_can_be_switched_off_and_is_off_in_the_public_demo(): void
    {
        config(['routewise.signup_enabled' => false]);
        $this->get('/register')->assertNotFound();
        $this->signup()->assertForbidden();

        config(['routewise.signup_enabled' => true, 'routewise.public_demo' => true]);
        $this->get('/register')->assertNotFound();
    }

    public function test_an_unverified_account_cannot_reach_the_app_until_it_verifies(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->get('/onboarding')->assertRedirect(route('verification.notice'));

        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($url)->assertRedirect();
        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->get('/dashboard')->assertRedirect(route('onboarding.create'));   // verified, but no workspace yet
    }

    public function test_a_verification_link_for_another_user_or_without_a_signature_is_refused(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();

        // Both are refused, with a plain message and the way to ask for a new link (not a dead-end 403 page).
        $this->actingAs($user)->get("/verify-email/{$user->id}/".sha1($user->email))->assertRedirect(route('verification.notice'))->assertSessionHas('error');   // unsigned
        $signedForOther = \Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $other->id, 'hash' => sha1($other->email)]);
        $this->get($signedForOther)->assertRedirect(route('verification.notice'))->assertSessionHas('error');
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
    }

    public function test_onboarding_creates_a_workspace_with_a_14_day_trial_and_makes_the_person_its_owner(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/onboarding', $this->workspaceInput())->assertRedirect(route('today'));

        $workspace = Workspace::firstOrFail();
        $this->assertSame('trial', $workspace->plan);
        $this->assertSame(14, (int) round(now()->diffInDays($workspace->trial_ends_at, true)));
        $this->assertSame('owner', $workspace->membershipOf($user)->role);
        $this->assertSame($workspace->id, $user->fresh()->current_workspace_id);
        $this->assertGreaterThan(0, $this->scopedRuleCount($workspace), 'Scoring rules are seeded for the new workspace');
        $this->get('/dashboard')->assertOk()->assertSee('Free trial');
        $this->get('/today')->assertOk()->assertSee('Free trial');   // the new screens say it too, not only the classic ones
    }

    private function scopedRuleCount(Workspace $workspace): int
    {
        return \App\Models\ScoringRule::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count();
    }

    public function test_onboarding_validates_its_fields(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/onboarding', $this->workspaceInput(['country' => 'ZZ', 'timezone' => 'Mars/Base', 'business_type' => 'x']))
            ->assertSessionHasErrors(['country', 'timezone', 'business_type']);
        $this->assertSame(0, Workspace::count());
    }

    public function test_a_person_can_own_only_a_limited_number_of_workspaces(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (range(1, 5) as $i) {
            $this->post('/onboarding', $this->workspaceInput(['name' => "Co {$i}"]))->assertRedirect(route('today'));
        }
        $this->post('/onboarding', $this->workspaceInput(['name' => 'Co 6']))->assertSessionHas('error');
        $this->assertSame(5, Workspace::count());
    }

    public function test_sample_data_is_optional_labelled_and_removable_without_touching_real_leads(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/onboarding', $this->workspaceInput(['sample_data' => '1']));
        $workspace = Workspace::firstOrFail();

        $this->assertSame(6, $this->inWorkspace($workspace, fn () => Lead::where('external_id', 'like', 'sample-%')->count()));

        $real = $this->inWorkspace($workspace, fn () => Lead::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'lead_source_id' => \App\Models\LeadSource::first()->id, 'first_name' => 'Real', 'email' => 'real@x.example', 'external_id' => 'crm-77', 'status' => 'synced', 'received_at' => now()]));

        $this->delete('/workspace/sample-data')->assertSessionHas('status');
        $this->assertSame(0, $this->inWorkspace($workspace, fn () => app(SampleData::class)->exists() ? 1 : 0));
        $this->assertNotNull($this->inWorkspace($workspace, fn () => Lead::find($real->id)));
    }

    private function inWorkspace(Workspace $workspace, callable $callback): mixed
    {
        return app(\App\Support\CurrentWorkspace::class)->runAs($workspace, $callback);
    }

    public function test_after_the_trial_ends_the_workspace_is_read_only(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/onboarding', $this->workspaceInput());
        $workspace = Workspace::firstOrFail();
        $workspace->forceFill(['trial_ends_at' => now()->subDay()])->save();

        $this->get('/leads/list')->assertOk();
        $this->get('/dashboard')->assertSee('trial has ended');
        $this->get('/today')->assertSee('trial has ended');
        $this->get('/leads/list')->assertSee('trial has ended');
        $this->post('/owners', ['name' => 'New', 'email' => 'n@x.example', 'capacity_per_day' => 5])->assertSessionHas('error');
        $this->assertSame(1, $this->inWorkspace($workspace, fn () => \App\Models\Owner::count()), 'only the person who signed up; the refused owner was not added');
        $this->put('/workspace', ['name' => 'Renamed', 'country' => 'PK', 'timezone' => 'Asia/Karachi', 'business_type' => 'agency'])->assertSessionHas('status');   // account management stays possible
    }

    public function test_the_person_who_signs_up_is_the_first_owner_of_leads_the_backup_owner_and_the_manager_address(): void
    {
        $user = User::factory()->create(['name' => 'Priya Sharma', 'email' => 'priya@clinic.example']);
        $this->actingAs($user)->post('/onboarding', $this->workspaceInput());
        $workspace = Workspace::firstOrFail();

        $this->inWorkspace($workspace, function () use ($user) {
            $me = \App\Models\Owner::firstOrFail();
            $this->assertSame(['Priya Sharma', 'priya@clinic.example', $user->id, true], [$me->name, $me->email, $me->user_id, $me->active]);
            $this->assertSame((string) $me->id, \App\Models\Setting::get('routing.fallback_owner_id'), 'a lead no rule fits goes to them, not to nobody');
            $this->assertSame('priya@clinic.example', app(\App\Services\Engage\EngageSettings::class)->managerEmail());
        });
    }

    public function test_a_workspace_with_practice_leads_says_so_on_today_and_the_way_out_works(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/onboarding', $this->workspaceInput() + ['sample_data' => '1']);

        $this->get('/today')->assertOk()->assertSee('You are looking at practice leads')->assertSee('/workspace#sample-data', false);
        $this->get('/workspace')->assertOk()->assertSee('id="sample-data"', false);
        $this->delete('/workspace/sample-data')->assertSessionHas('status');
        $this->get('/today')->assertOk()->assertDontSee('You are looking at practice leads');
    }

    public function test_the_sources_page_starts_with_plain_steps_for_someone_who_is_not_a_developer(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/onboarding', $this->workspaceInput() + ['sample_data' => '1']);

        $this->get('/sources')->assertOk()->assertSee('How do I get my leads in?')->assertSee('Note to send to your web developer')
            ->assertSee('Add a lead by hand')->assertSee('Import it as a CSV file')->assertSee('/api/v1/webhooks/sample-', false);
    }

    public function test_an_invitation_link_stays_on_screen_until_it_is_closed_when_no_email_can_be_sent(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/onboarding', $this->workspaceInput());

        $html = $this->from('/team')->followingRedirects()->post('/team/invitations', ['email' => 'dr.amit@example.test', 'role' => 'member'])->assertOk()->getContent();

        $this->assertStringContainsString('/invitations/', $html);
        $this->assertStringContainsString('data-ms="0"', $html, 'a link that is shown once must not vanish after a few seconds');
    }

    public function test_forgot_password_answers_the_same_for_known_and_unknown_addresses(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'known@customer.example']);

        $known = $this->post('/forgot-password', ['email' => 'Known@Customer.example']);
        $unknown = $this->post('/forgot-password', ['email' => 'nobody@customer.example']);

        $this->assertSame(session('status'), 'If that address has an account, a reset link is on its way.');
        $known->assertSessionHas('status');
        $unknown->assertSessionHas('status', session('status'));
        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertCount(1);
    }

    public function test_a_reset_link_works_once_and_changes_the_password(): void
    {
        $user = User::factory()->create(['email' => 'known@customer.example', 'password' => 'old-password-123']);
        $token = Password::createToken($user);
        $new = ['token' => $token, 'email' => 'known@customer.example', 'password' => 'brand-new-pass-456', 'password_confirmation' => 'brand-new-pass-456'];

        $this->post('/reset-password', $new)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('brand-new-pass-456', $user->fresh()->password));

        $this->post('/reset-password', $new)->assertSessionHasErrors('email');   // the token is spent
    }

    public function test_login_is_case_insensitive_on_email_and_gives_one_answer_for_every_failure(): void
    {
        User::factory()->create(['email' => 'known@customer.example', 'password' => 'right-password-1']);

        $wrongPassword = $this->post('/login', ['email' => 'known@customer.example', 'password' => 'nope']);
        $unknownUser = $this->post('/login', ['email' => 'nobody@customer.example', 'password' => 'nope']);
        $wrongPassword->assertSessionHasErrors(['email' => 'That email and password do not match. Check both, or reset your password.']);
        $unknownUser->assertSessionHasErrors(['email' => 'That email and password do not match. Check both, or reset your password.']);
        $this->assertGuest();

        $this->post('/login', ['email' => 'KNOWN@customer.example', 'password' => 'right-password-1'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_one_account_cannot_be_guessed_at_without_end_even_from_many_addresses(): void
    {
        User::factory()->create(['email' => 'target@customer.example', 'password' => 'right-password-1']);

        foreach (range(1, 8) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->post('/login', ['email' => 'target@customer.example', 'password' => "guess-{$i}"])->assertSessionHasErrors('email');
        }
        // Now even the right password is refused for a while, and the message says so.
        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->post('/login', ['email' => 'target@customer.example', 'password' => 'right-password-1']);
        $response->assertSessionHasErrors(['email' => 'Too many sign-in attempts for this account. Try again in 15 minutes, or reset your password.']);
        $this->assertGuest();
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['email' => 'x@customer.example', 'password' => 'nope']);
        }

        $this->post('/login', ['email' => 'x@customer.example', 'password' => 'nope'])->assertStatus(429);
    }

    public function test_a_signed_in_person_can_change_their_password_with_the_current_one(): void
    {
        $user = User::factory()->create(['password' => 'old-password-123']);
        $this->actingAs($user);

        $this->put('/account/security/password', ['current_password' => 'wrong', 'new_password' => 'brand-new-pass-456', 'new_password_confirmation' => 'brand-new-pass-456'])->assertSessionHasErrors('current_password');
        $this->put('/account/security/password', ['current_password' => 'old-password-123', 'new_password' => 'short1', 'new_password_confirmation' => 'short1'])->assertSessionHasErrors('new_password');
        $this->put('/account/security/password', ['current_password' => 'old-password-123', 'new_password' => 'old-password-123', 'new_password_confirmation' => 'old-password-123'])->assertSessionHasErrors('new_password');
        $this->put('/account/security/password', ['current_password' => 'old-password-123', 'new_password' => 'brand-new-pass-456', 'new_password_confirmation' => 'different-456789'])->assertSessionHasErrors('new_password');
        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password), 'nothing changed after the refusals');

        $this->put('/account/security/password', ['current_password' => 'old-password-123', 'new_password' => 'brand-new-pass-456', 'new_password_confirmation' => 'brand-new-pass-456'])->assertRedirect(route('security.show'))->assertSessionHas('status');
        $this->assertTrue(Hash::check('brand-new-pass-456', $user->fresh()->password));
    }

    public function test_changing_the_sign_in_email_needs_the_password_and_a_new_verification(): void
    {
        Notification::fake();
        $other = User::factory()->create(['email' => 'taken@customer.example']);
        $user = User::factory()->create(['email' => 'old@customer.example', 'password' => 'right-password-1']);
        $this->actingAs($user);

        $this->put('/account/email', ['new_email' => 'new@customer.example', 'email_password' => 'wrong'])->assertSessionHasErrors('email_password');
        $this->put('/account/email', ['new_email' => 'taken@customer.example', 'email_password' => 'right-password-1'])->assertSessionHasErrors('new_email');
        $this->assertSame('old@customer.example', $user->fresh()->email);

        $this->put('/account/email', ['new_email' => 'New@Customer.example', 'email_password' => 'right-password-1'])->assertRedirect(route('verification.notice'));
        $this->assertSame('new@customer.example', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at, 'the new address must be confirmed first');
        Notification::assertSentTo($user->fresh(), VerifyEmail::class);
    }

    public function test_the_sign_out_address_typed_by_hand_leads_to_sign_in(): void
    {
        $this->get('/logout')->assertRedirect('/login');
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->get('/login')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options');
    }
}
