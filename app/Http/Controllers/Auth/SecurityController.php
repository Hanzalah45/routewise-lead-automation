<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ExportAccountData;
use App\Actions\Auth\TwoFactor;
use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A person's own sign-in security: the authenticator-app second step and its recovery codes. */
class SecurityController extends Controller
{
    public function show(Request $request, TwoFactor $twoFactor): View
    {
        $user = $request->user();
        $enrolling = ! $user->hasTwoFactor() && filled($user->two_factor_secret);

        return view('account.security', [
            'user' => $user,
            'enrolling' => $enrolling,
            'secret' => $enrolling ? $user->two_factor_secret : null,
            'uri' => $enrolling ? Totp::uri($user->two_factor_secret, $user->email, config('app.name')) : null,
            'left' => $twoFactor->remaining($user),
            'codes' => $request->session()->get('recovery_codes'),
        ]);
    }

    public function begin(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        // Turning this on locks the real owner out if someone borrowed a signed-in browser, so the password is asked first.
        $twoFactor->requirePassword($request->user(), (string) $request->validate(['begin_password' => ['required', 'string', 'max:200']])['begin_password'], 'begin_password');
        $twoFactor->begin($request->user());

        return redirect()->route('security.show');
    }

    public function confirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $codes = $twoFactor->confirm($request->user(), (string) $request->validate(['code' => ['required', 'string', 'max:20']])['code']);

        return redirect()->route('security.show')->with('recovery_codes', $codes)->with('status', __('Two-step sign-in is on. Save your recovery codes now: they are shown once.'));
    }

    public function regenerate(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $codes = $twoFactor->regenerate($request->user(), (string) $request->validate(['regen_password' => ['required', 'string', 'max:200']])['regen_password'], 'regen_password');

        return redirect()->route('security.show')->with('recovery_codes', $codes)->with('status', __('New recovery codes made. The old ones no longer work.'));
    }

    /** A download of the person's own data. Asks for the password again so a left-open browser cannot pull it. */
    public function export(Request $request, ExportAccountData $export): StreamedResponse
    {
        $request->validate(['export_password' => ['required', 'string']]);
        if (! Hash::check((string) $request->input('export_password'), $request->user()->password)) {
            throw RuleViolation::onField('export_password', 'That password is not right.');
        }
        $data = $export->handle($request->user());

        return response()->streamDownload(
            fn () => print json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'my-routewise-data-'.now()->format('Y-m-d').'.json',
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']
        );
    }

    public function disable(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $data = $request->validate(['off_password' => ['required', 'string', 'max:200'], 'code' => ['required', 'string', 'max:40']]);
        $twoFactor->disable($request->user(), $data['off_password'], $data['code'], 'off_password');

        return redirect()->route('security.show')->with('status', __('Two-step sign-in is off.'));
    }

    /** A new sign-in email: needs the password, and the new address must be verified before the account can be used again. */
    public function changeEmail(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->merge(['new_email' => is_string($request->input('new_email')) ? mb_strtolower(trim($request->input('new_email'))) : $request->input('new_email')]);   // checked the way it is saved, so a different capital letter cannot slip past the unique check
        $data = $request->validate([
            'new_email' => ['required', 'email:rfc', 'max:190', \Illuminate\Validation\Rule::unique('users', 'email')->ignore($request->user()->id)],
            'email_password' => ['required', 'string', 'max:200'],
        ], ['new_email.unique' => __('There is already an account with this email.'), 'new_email.required' => __('Enter the new email address.')], ['new_email' => 'new email', 'email_password' => 'password']);
        $twoFactor->requirePassword($request->user(), $data['email_password'], 'email_password');

        $new = mb_strtolower(trim($data['new_email']));
        if ($new === mb_strtolower($request->user()->email)) {
            return back()->withErrors(['new_email' => 'That is already your email address.']);
        }
        $request->user()->forceFill(['email' => $new, 'email_verified_at' => null])->save();
        $request->user()->sendEmailVerificationNotification();
        \App\Models\AuditLog::record('account.email_changed', $request->user(), null, ['to' => $new]);

        return redirect()->route('verification.notice')->with('status', __('We sent a link to :new. Open it to confirm the new address.', ['new' => $new]));
    }

    /** The name teammates see. (The sign-in email stays as it is: changing it needs a new verification.) */
    public function updateProfile(Request $request): RedirectResponse
    {
        $data = $request->validate(['profile_name' => ['required', 'string', 'min:2', 'max:120']], ['profile_name.required' => __('Enter your name.'), 'profile_name.min' => __('Your name needs at least 2 characters.')], ['profile_name' => 'name']);
        $request->user()->forceFill(['name' => trim($data['profile_name'])])->save();
        \App\Models\AuditLog::record('account.name_changed', $request->user());

        return redirect()->route('security.show')->with('status', __('Your name was saved.'));
    }

    /** Changing the password while signed in: needs the current one, signs every other device out, keeps this one. */
    public function changePassword(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:200'],
            'new_password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(10)->max(72)->letters()->numbers(), 'different:current_password'],
        ], ['new_password.confirmed' => __('The two new passwords do not match.'), 'new_password.different' => 'The new password must be different from the current one.']);
        // The password hash only reads the first 72 bytes, so a password of accented or non-Latin letters must be counted in bytes.
        if (strlen($data['new_password']) > 72) {
            return back()->withErrors(['new_password' => 'That password is too long. Use at most 72 characters (fewer if it has accented or non-Latin letters).']);
        }
        $user = $request->user();
        $twoFactor->requirePassword($user, $data['current_password'], 'current_password');

        $user->forceFill(['password' => $data['new_password'], 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
        if (config('session.driver') === 'database') {
            \Illuminate\Support\Facades\DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        }
        \App\Models\AuditLog::record('auth.password_changed', $user);

        return redirect()->route('security.show')->with('status', __('Password changed. Other devices were signed out.'));
    }
}
