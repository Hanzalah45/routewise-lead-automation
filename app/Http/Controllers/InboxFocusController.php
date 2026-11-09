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
            return view('inbox-focus', ['tab' => $tab, 'tabs' => InboxController::TABS, 'counts' => $counts, 'review' => $review, 'list' => collect(), 'lead' => null, 'thread' => collect(), 'threadTotal' => 0, 'threadSize' => 50, 'chosen' => true, 'unmatched' => UnmatchedMessage::where('state', 'open')->orderByDesc('received_at')->limit(50)->get()]);
        }

        $chosen = $request->filled('lead');
        // 30 conversations a page, most recent first. The page may be past the end after replies were answered: then the last real page.
        $list = \App\Support\Paging::guard(($tab === 'reply' ? (clone $threads)->where('direction', 'in') : $threads)->paginate(30)->withQueryString());
        $wanted = (string) $request->query('lead', '');
        // The chosen conversation is looked up by itself, so it opens even when it is not on this page of the list.
        $lead = $wanted !== '' ? Lead::visible()->with('owner')->where('uuid', $wanted)->first() : null;
        $lead ??= $list->first()?->lead;

        // The newest 50 messages of the conversation, oldest first; "Show 50 earlier" asks for 100, 150 and so on (never the first 100 by age, which hid the latest reply).
        $threadSize = max(50, min(500, (int) $request->query('thread', 50)));
        $threadAll = $lead ? $lead->messages()->whereIn('channel', ['email', 'whatsapp']) : null;
        $threadTotal = $threadAll ? (clone $threadAll)->count() : 0;
        $thread = $threadAll ? (clone $threadAll)->reorder('id', 'desc')->limit($threadSize)->get()->reverse()->values() : collect();

        return view('inbox-focus', ['tab' => $tab, 'tabs' => InboxController::TABS, 'counts' => $counts, 'review' => $review, 'list' => $list, 'lead' => $lead, 'thread' => $thread, 'threadTotal' => $threadTotal, 'threadSize' => $threadSize, 'chosen' => $chosen, 'unmatched' => collect()]);
    }
}
