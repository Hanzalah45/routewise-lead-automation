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
        $uuid = trim((string) $request->validate(['lead' => ['required', 'string', 'max:80']])['lead']);
        $lead = Lead::visible()->where('uuid', basename($uuid))->first();
        if (! $lead) {
            return back()->withErrors(['lead' => 'No lead with that ID. Copy it from the end of the lead page address.']);
        }
        if ($message->state !== 'open') {
            return back()->with('error', 'This message was already handled.');
        }

        $inbound->attach($message, $lead, $request->user());
        AuditLog::record('inbox.attached', $request->user(), $message, ['lead' => $lead->uuid]);

        return back()->with('status', 'Message attached to '.$lead->fullName().'.');
    }

    public function dismiss(Request $request, UnmatchedMessage $message): RedirectResponse
    {
        if ($message->state !== 'open') {
            return back()->with('error', 'This message was already handled.');
        }
        $message->forceFill(['state' => 'dismissed', 'resolved_by' => $request->user()->id, 'resolved_at' => now()])->save();
        AuditLog::record('inbox.dismissed', $request->user(), $message);

        return back()->with('status', 'Message dismissed. It stays in the audit log.');
    }
}
