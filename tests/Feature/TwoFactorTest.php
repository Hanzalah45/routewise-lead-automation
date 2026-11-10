<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** The authenticator-app second step: enrolment, sign-in, recovery codes, replay and lock-out. */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $this->user = User::factory()->admin()->create(['password' => 'a-long-password-1']);
    }

    /** Enrols through the pages and returns [secret, recovery codes]. */
    private function enrol(): array
    {
        $this->actingAs($this->user)->post(route('security.begin'), ['begin_password' => 'a-long-password-1'])->assertRedirect(route('security.show'));
        $secret = $this->user->refresh()->two_factor_secret;
        $response = $this->actingAs($this->user)->post(route('security.confirm'), ['code' => Totp::code($secret, Totp::step())]);
        $response->assertRedirect(route('security.show'));
        $codes = session('recovery_codes');
        $this->post('/logout');
        $this->travel(31)->seconds();   // the confirming code's step is spent, so sign-in needs a later one, as it would for a person

        return [$secret, $codes];
    }

    private function password(string $email = null)
    {
        return $this->post('/login', ['email' => $email ?? $this->user->email, 'password' => 'a-long-password-1']);
    }

    public function test_totp_matches_the_rfc_6238_test_vector(): void
    {
        // RFC 6238 appendix B, SHA-1, secret "12345678901234567890", T = 59 s gives 94287082 (8 digits); the last 6 are what this app shows.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::code($secret, Totp::step(59)));
        $this->assertSame('081804', Totp::code($secret, Totp::step(1111111109)));
    }

    public function test_a_code_is_refused_when_it_is_old_malformed_or_already_used(): void
    {
        $secret = Totp::secret();
        $now = 1_800_000_000;
        $step = Totp::step($now);

        $this->assertSame($step, Totp::verify($secret, Totp::code($secret, $step), null, $now));
        $this->assertSame($step - 1, Totp::verify($secret, Totp::code($secret, $step - 1), null, $now), 'one step of clock drift is allowed');
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step - 3), null, $now));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step), $step, $now), 'a step already used is refused');
        $this->assertNull(Totp::verify($secret, '12345', null, $now));
        $this->assertNull(Totp::verify($secret, 'abcdef', null, $now));
    }

    public function test_setup_does_nothing_at_sign_in_until_a_right_code_confirms_it(): void
    {
        $this->actingAs($this->user)->post(route('security.begin'), ['begin_password' => 'a-long-password-1']);
        $user = $this->user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse($user->hasTwoFactor());

        $this->post(route('security.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($this->user->refresh()->hasTwoFactor());

        $this->post('/logout');
        $this->password()->assertRedirect(route('today'));
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_enrolling_shows_recovery_codes_once_and_keeps_only_hashes(): void
    {
        [$secret, $codes] = $this->enrol();

        $this->assertCount(8, $codes);
        $user = $this->user->refresh();
        $this->assertTrue($user->hasTwoFactor());
        $this->assertNotContains($codes[0], $user->two_factor_recovery_codes);
        $this->assertContains(hash('sha256', str_replace('-', '', $codes[0])), $user->two_factor_recovery_codes);
        $this->assertNotEquals($secret, $user->getRawOriginal('two_factor_secret'), 'the secret is encrypted at rest');
        $this->assertTrue(AuditLog::where('action', 'auth.two_factor_enabled')->exists());
    }

    public function test_the_password_alone_does_not_sign_in_once_two_factor_is_on(): void
    {
        $this->enrol();

        $this->password()->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Enter your code');
    }

    public function test_a_wrong_password_never_reaches_the_code_step(): void
    {
        $this->enrol();

        $this->post('/login', ['email' => $this->user->email, 'password' => 'not-the-password'])->assertSessionHasErrors('email');
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
    }

    public function test_a_right_code_finishes_the_sign_in_and_is_audited(): void
    {
        [$secret] = $this->enrol();
        $this->password();

        $this->post(route('two-factor.verify'), ['code' => Totp::code($secret, Totp::step())])->assertRedirect(route('today'));

        $this->assertAuthenticatedAs($this->user);
        $this->assertTrue(AuditLog::where('action', 'auth.login')->where('user_id', $this->user->id)->get()->contains(fn ($l) => ($l->meta['two_factor'] ?? false) === true));
    }

    public function test_the_same_code_cannot_be_used_twice(): void
    {
        [$secret] = $this->enrol();
        $this->password();
        $code = Totp::code($secret, Totp::step());
        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect(route('today'));
        $this->post('/logout');

        $this->password();
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_recovery_code_signs_in_once_then_is_gone(): void
    {
        [, $codes] = $this->enrol();

        $this->password();
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertRedirect(route('today'));
        $this->assertCount(7, $this->user->refresh()->two_factor_recovery_codes);
        $this->post('/logout');

        $this->password();
        $this->post(route('two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertTrue(AuditLog::where('action', 'auth.two_factor_recovery_used')->exists());
    }

    public function test_five_wrong_codes_end_the_attempt(): void
    {
        $this->enrol();
        $this->password();

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('two-factor.verify'), ['code' => '111111'])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.verify'), ['code' => '111111'])->assertRedirect(route('login'));

        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(AuditLog::where('action', 'auth.two_factor_locked')->exists());
    }

    public function test_an_expired_challenge_asks_for_the_password_again(): void
    {
        [$secret] = $this->enrol();
        $this->password();
        $this->travel(11)->minutes();

        $this->post(route('two-factor.verify'), ['code' => Totp::code($secret, Totp::step())])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_turning_it_off_needs_the_password_and_a_code(): void
    {
        [$secret] = $this->enrol();
        $this->actingAs($this->user);
        $this->travel(31)->seconds();   // the confirming code's step is spent; a fresh one is needed
        $code = Totp::code($secret, Totp::step());

        $this->delete(route('security.disable'), ['off_password' => 'wrong-password', 'code' => $code])->assertSessionHasErrors('off_password');
        $this->assertTrue($this->user->refresh()->hasTwoFactor());

        $this->delete(route('security.disable'), ['off_password' => 'a-long-password-1', 'code' => $code])->assertRedirect(route('security.show'));
        $user = $this->user->refresh();
        $this->assertFalse($user->hasTwoFactor());
        $this->assertNull($user->two_factor_secret);
        $this->assertTrue(Hash::check('a-long-password-1', $user->password));
    }

    public function test_new_recovery_codes_replace_the_old_ones_and_need_the_password(): void
    {
        [, $old] = $this->enrol();
        $this->actingAs($this->user);

        $this->post(route('security.regenerate'), ['regen_password' => 'wrong'])->assertSessionHasErrors('regen_password');
        $this->post(route('security.regenerate'), ['regen_password' => 'a-long-password-1'])->assertRedirect(route('security.show'));
        $new = session('recovery_codes');

        $this->assertCount(8, $new);
        $this->assertEmpty(array_intersect($old, $new));
        $this->assertNotContains(hash('sha256', str_replace('-', '', $old[0])), $this->user->refresh()->two_factor_recovery_codes);
    }

    public function test_the_security_page_never_prints_the_secret_once_it_is_on(): void
    {
        [$secret] = $this->enrol();

        $this->actingAs($this->user)->get(route('security.show'))->assertOk()->assertSee('Two-step sign-in')->assertDontSee($secret);
    }

    public function test_the_second_step_is_not_offered_on_the_public_demo(): void
    {
        config(['routewise.public_demo' => true]);

        $this->post('/login', ['email' => $this->user->email, 'password' => 'a-long-password-1'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_secret_and_codes_stay_out_of_serialised_users(): void
    {
        $this->enrol();

        $array = $this->user->refresh()->toArray();
        $this->assertArrayNotHasKey('two_factor_secret', $array);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $array);
    }
}
