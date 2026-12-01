<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CalendarFeed;
use App\Models\Meeting;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\IcsBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * "My calendar": a private address a person adds to Google Calendar, Outlook or Apple Calendar so their meetings appear there and stay up to date.
 * The address is a secret (anyone who has it can read that person's meetings), so only a hash is kept, it is shown once, and it can be replaced or switched off.
 * The feed shows exactly the meetings that person may open in HizFlow, nothing more, and holds no phone numbers or email addresses.
 */
class CalendarFeedController extends Controller
{
    public const PAST_DAYS = 7;
    public const AHEAD_DAYS = 90;
    public const MAX = 500;

    public function show(Request $request): View
    {
        return view('calendar.feed', ['feed' => CalendarFeed::where('user_id', $request->user()->id)->first(), 'url' => $request->session()->get('calendar_url')]);
    }

    public function create(Request $request): RedirectResponse
    {
        $token = CalendarFeed::issue($request->user()->id);
        AuditLog::record('calendar.feed_issued', $request->user(), null, []);

        return redirect()->route('calendar.settings')->with('calendar_url', route('calendar.feed', $token));
    }

    public function destroy(Request $request): RedirectResponse
    {
        CalendarFeed::where('user_id', $request->user()->id)->delete();
        AuditLog::record('calendar.feed_removed', $request->user(), null, []);

        return redirect()->route('calendar.settings')->with('status', __('Calendar address switched off. Calendars that used it will stop updating.'));
    }

    /** The file a calendar app fetches. No sign-in: the secret in the address is the key. Anything wrong answers the same plain 404. */
    public function feed(Request $request, string $token): Response
    {
        $missing = fn () => response('Not found', 404, ['Content-Type' => 'text/plain', 'X-Robots-Tag' => 'noindex']);
        $feed = strlen($token) === 48 ? CalendarFeed::withoutGlobalScope('workspace')->where('token_hash', CalendarFeed::hash($token))->first() : null;
        $workspace = $feed ? Workspace::find($feed->workspace_id) : null;
        if (! $feed || ! $workspace || ! $workspace->isActive()) {
            return $missing();
        }

        return app(CurrentWorkspace::class)->runAs($workspace, function () use ($feed, $workspace, $request, $missing) {
            $user = $workspace->users()->whereKey($feed->user_id)->first();   // only a current, active member
            if (! $user instanceof User) {
                return $missing();
            }
            $feed->forceFill(['last_used_at' => now()])->saveQuietly();
            $meetings = $this->meetingsFor($user);

            return response(app(IcsBuilder::class)->feed($meetings, $request->getHost(), $workspace->name.' meetings'), 200, [
                'Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'inline; filename="routewise.ics"', 'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex',
            ]);
        });
    }

    /** The meetings this person may open themselves, by the same visibility rules as the lists. */
    private function meetingsFor(User $user)
    {
        $visibility = app(\App\Support\RecordVisibility::class);
        $before = Auth::user();
        try {
            Auth::setUser($user);
            $visibility->flush();

            return Meeting::visible()->with('lead')->whereIn('status', ['scheduled', 'cancelled'])
                ->where('starts_at', '>=', now()->subDays(self::PAST_DAYS))->where('starts_at', '<=', now()->addDays(self::AHEAD_DAYS))
                ->orderBy('starts_at')->limit(self::MAX)->get();
        } finally {
            $before ? Auth::setUser($before) : Auth::forgetUser();
            $visibility->flush();
        }
    }
}
