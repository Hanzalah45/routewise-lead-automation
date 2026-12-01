<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Message;
use App\Models\UnmatchedMessage;
use App\Services\Messaging\InboundMessages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One place to see who wrote last, across email and WhatsApp. A lead appears once, by its most recent message. Only leads the person may read
 * appear. Messages no single lead could be matched to wait in "Unmatched" for a manager.
 */
class InboxController extends Controller
{
    public const TABS = ['reply' => 'Needs a reply', 'all' => 'All conversations', 'unmatched' => 'Unmatched'];

    public function attach(Request $request, UnmatchedMessage $message, InboundMessages $inbound): RedirectResponse
    {
        // Errors carry the message's own key, so only that row shows the problem. A pasted lead address still works as well as a search choice.
        $uuid = trim((string) $request->input('lead', ''));
        $lead = $uuid !== '' && mb_strlen($uuid) <= 200 ? Lead::visible()->where('uuid', basename($uuid))->first() : null;
        if (! $lead) {
            return back()->withErrors(["lead_row_{$message->id}" => 'Choose a lead from the list: search by name, email or company.']);
        }
        if ($message->state !== 'open') {
            return back()->with('error', __('This message was already handled.'));
        }

        $inbound->attach($message, $lead, $request->user());
        AuditLog::record('inbox.attached', $request->user(), $message, ['lead' => $lead->uuid]);

        return back()->with('status', __('Message attached to :full_name.', ['full_name' => $lead->fullName()]));
    }

    public function dismiss(Request $request, UnmatchedMessage $message): RedirectResponse
    {
        if ($message->state !== 'open') {
            return back()->with('error', __('This message was already handled.'));
        }
        $message->forceFill(['state' => 'dismissed', 'resolved_by' => $request->user()->id, 'resolved_at' => now()])->save();
        AuditLog::record('inbox.dismissed', $request->user(), $message);

        return back()->with('status', __('Message dismissed. It stays in the audit log.'));
    }
}
