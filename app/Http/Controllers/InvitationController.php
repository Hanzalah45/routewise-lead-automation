<?php

namespace App\Http\Controllers;

use App\Actions\Team\AcceptInvitation;
use App\Models\Invitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The page behind an emailed invitation link. Whatever is wrong with a link (unknown, expired, revoked, used) gets the same
 * answer. Accepting is App\Actions\Team\AcceptInvitation.
 */
class InvitationController extends Controller
{
    public function show(Request $request, string $token): View|RedirectResponse|Response
    {
        $invitation = Invitation::findUsable($token);
        if (! $invitation) {
            return response()->view('invitations.invalid', [], 404);
        }

        $user = $request->user();
        if (! $user) {
            redirect()->setIntendedUrl(route('invitations.show', $token));   // come back here after signing in or signing up

            return view('invitations.guest', ['invitation' => $invitation, 'canRegister' => config('routewise.signup_enabled') && ! config('routewise.public_demo')]);
        }

        redirect()->setIntendedUrl(route('invitations.show', $token));   // signing out, or verifying the email, brings the person back here

        return view('invitations.show', ['invitation' => $invitation, 'token' => $token, 'matches' => $invitation->isFor($user->email), 'verified' => $user->hasVerifiedEmail()]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $accept): RedirectResponse
    {
        $invitation = $accept->handle($token, $request->user());

        return redirect()->route('today')->with('status', __('You joined :name as :role.', ['name' => $invitation->workspace->name, 'role' => $invitation->role]));
    }
}
