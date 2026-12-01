<?php

namespace App\Actions\Auth;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\Hash;

/** Enrolling, using and removing the authenticator-app second step. Recovery codes are shown once and kept only as hashes. */
class TwoFactor
{
    /** Starts (or restarts) enrolment: a fresh secret that does nothing at sign-in until a code from the app confirms it. */
    public function begin(User $user): string
    {
        if ($user->hasTwoFactor()) {
            throw RuleViolation::because(__('Two-step sign-in is already on. Turn it off first to set it up again.'));
        }
        $secret = Totp::secret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();

        return $secret;
    }

    /** @return list<string> the recovery codes, readable this once */
    public function confirm(User $user, string $code): array
    {
        if ($user->hasTwoFactor() || blank($user->two_factor_secret)) {
            throw RuleViolation::because(__('Start the setup again to get a new secret.'));
        }
        $step = Totp::verify($user->two_factor_secret, $code);
        if ($step === null) {
            throw RuleViolation::onField('code', 'That code is not right. Enter the 6 digits your app shows now.');
        }
        $codes = $this->newCodes($user);
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->save();
        AuditLog::record('auth.two_factor_enabled', $user);

        return $codes;
    }

    /** A code from the app (never the same one twice) or an unused recovery code. */
    public function check(User $user, string $input): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }
        $step = Totp::verify($user->two_factor_secret, $input, $user->two_factor_last_step);
        if ($step !== null) {
            $user->forceFill(['two_factor_last_step' => $step])->save();

            return true;
        }

        $hash = $this->hash($input);
        $left = array_values(array_filter($user->two_factor_recovery_codes ?? [], fn ($h) => ! hash_equals($h, $hash)));
        if (count($left) === count($user->two_factor_recovery_codes ?? [])) {
            return false;
        }
        $user->forceFill(['two_factor_recovery_codes' => $left])->save();
        AuditLog::record('auth.two_factor_recovery_used', $user, null, ['left' => count($left)], $user->currentWorkspace());

        return true;
    }

    public function disable(User $user, string $password, string $code, string $field = 'password'): void
    {
        $this->requirePassword($user, $password, $field);
        if (! $this->check($user, $code)) {
            throw RuleViolation::onField('code', 'That code is not right.');
        }
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        AuditLog::record('auth.two_factor_disabled', $user);
    }

    /** @return list<string> */
    public function regenerate(User $user, string $password, string $field = 'password'): array
    {
        $this->requirePassword($user, $password, $field);
        if (! $user->hasTwoFactor()) {
            throw RuleViolation::because(__('Turn two-step sign-in on first.'));
        }
        $codes = $this->newCodes($user);
        $user->save();
        AuditLog::record('auth.two_factor_codes_regenerated', $user);

        return $codes;
    }

    public function remaining(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    /** Used by every screen that asks for the password again; the field name says which form the message belongs to. */
    public function requirePassword(User $user, string $password, string $field = 'password'): void
    {
        if (! Hash::check($password, $user->password)) {
            throw RuleViolation::onField($field, 'That password is not right.');
        }
    }

    /** @return list<string> */
    private function newCodes(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = strtolower(bin2hex(random_bytes(2)).'-'.bin2hex(random_bytes(3)));
        }
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn ($c) => $this->hash($c), $codes)]);

        return $codes;
    }

    private function hash(string $code): string
    {
        return hash('sha256', strtolower(preg_replace('/[\s-]+/', '', $code)));
    }
}
