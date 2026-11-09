<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Message;
use App\Models\UnmatchedMessage;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Inbox, as one conversation at a time: the people who wrote last on the left, the whole thread on the right.
 * Same data and the same rules as the classic inbox (only leads the person may read; unmatched messages are for managers).
 */
class InboxFocusController extends Controller
{
    public function __invoke(Request $request): View
    {
        $review = $request->user()->can('review');
        $tab = in_array($request->query('tab'), array_keys(InboxController::TABS), true) ? $request->query('tab') : 'reply';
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

        if ($tab === 'unmatched') {
            return view('inbox-focus', ['tab' => $tab, 'tabs' => InboxController::TABS, 'counts' => $counts, 'review' => $review, 'list' => collect(), 'lead' => null, 'thread' => collect(), 'chosen' => true, 'unmatched' => UnmatchedMessage::where('state', 'open')->orderByDesc('received_at')->limit(50)->get()]);
        }

        $chosen = $request->filled('lead');
        $list = ($tab === 'reply' ? (clone $threads)->where('direction', 'in') : $threads)->limit(50)->get();
        $wanted = (string) $request->query('lead', '');
        $selected = $list->first(fn (Message $m) => $m->lead->uuid === $wanted) ?? $list->first();
        $lead = $selected?->lead;
        $thread = $lead ? $lead->messages()->whereIn('channel', ['email', 'whatsapp'])->orderBy('id')->limit(100)->get() : collect();

        return view('inbox-focus', ['tab' => $tab, 'tabs' => InboxController::TABS, 'counts' => $counts, 'review' => $review, 'list' => $list, 'lead' => $lead, 'thread' => $thread, 'chosen' => $chosen, 'unmatched' => collect()]);
    }
}
