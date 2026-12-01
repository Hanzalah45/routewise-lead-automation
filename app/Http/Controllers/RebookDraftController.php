<?php

namespace App\Http\Controllers;

use App\Actions\Leads\SendLeadEmail;
use App\Models\Lead;
use App\Models\Meeting;
use App\Services\Booking\BookingSettings;
use App\Services\Engage\EngageSettings;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** After a no-show: writes an email offering a new time, with the booking page link, into the normal email box. A person reads it and presses Send. */
class RebookDraftController extends Controller
{
    public static function missed(Lead $lead): ?Meeting
    {
        return Meeting::where('lead_id', $lead->id)->where('status', 'no_show')->where('starts_at', '>', now()->subDays(30))->orderByDesc('starts_at')->first();
    }

    public function draft(Request $request, Lead $lead, BookingSettings $settings, EngageSettings $engage, WorkspaceTime $time): RedirectResponse
    {
        $back = fn () => redirect()->route('leads.show', $lead->uuid);
        $missed = self::missed($lead);
        if (! $missed) {
            return $back()->with('error', __('This lead has no recent missed meeting.'));
        }
        if (! $settings->enabled()) {
            return $back()->with('error', __('Turn on the booking page first (Settings > Booking page), so there is a link to offer.'));
        }
        if (! SendLeadEmail::canEmail($lead) || $lead->erased_at !== null) {
            return $back()->with('error', __('This lead has no usable email address, or did not agree to be contacted.'));
        }
        $first = trim((string) $lead->first_name) ?: 'there';
        $link = route('book.page', app(CurrentWorkspace::class)->require()->slug);
        $body = "Hi {$first}, we missed you at \"{$missed->title}\" on ".$time->show($missed->starts_at, 'D j M').". These things happen. If you would still like to meet, pick a new time here: {$link}\n\nThank you, ".explode(' ', trim($request->user()->name))[0]."\n{$engage->brand()}";

        return redirect()->to(route('leads.show', $lead->uuid).'#email')->with('draft', ['channel' => 'email', 'subject' => 'Shall we find a new time, '.$first.'?', 'body' => $body, 'label' => 'missed-meeting offer', 'is_ai' => false, 'note' => null, 'kind' => 'rebook']);
    }
}
