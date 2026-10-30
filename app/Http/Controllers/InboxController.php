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

    public function index(Request $request): View
    {
        $review = $request->user()->can('review');
        $tab = in_array($request->query('tab'), array_keys(self::TABS), true) ? $request->query('tab') : 'reply';
        if ($tab === 'unmatched' && ! $review) {
            $tab = 'reply';
        }

        $visible = Lead::visible()->select('id');
        $latest = Message::whereIn('lead_id', $visible)->whereIn('channel', ['email', 'whatsapp'])->selectRaw('lead_id, max(id) as last_id')->groupBy('lead_id');
        $threads = Message::query()->joinSub($latest, 'l', fn ($j) => $j->on('messages.id', '=', 'l.last_id'))->with('lead.owner')->select('messages.*')->orderByDesc('messages.id');
        $counts = [
            'reply' => (clone $threads)->where('direction', 'in')->count(),
            'all' => (clone $threads)->count(),
            'unmatched' => $review ? UnmatchedMessage::where('state', 'open')->count() : 0,
        ];

        $rows = match ($tab) {
            'unmatched' => UnmatchedMessage::where('state', 'open')->orderByDesc('received_at')->paginate(20)->withQueryString(),
            'reply' => (clone $threads)->where('direction', 'in')->paginate(20)->withQueryString(),
            default => $threads->paginate(20)->withQueryString(),
        };

        return view('inbox.index', ['tab' => $tab, 'tabs' => self::TABS, 'rows' => $rows, 'counts' => $counts, 'review' => $review]);
    }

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
