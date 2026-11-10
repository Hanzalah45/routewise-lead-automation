<?php

namespace App\Http\Controllers;

use App\Models\OutboxMessage;
use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only logs: inbound webhook deliveries and the simulated notification outbox. */
class LogController extends Controller
{
    public function deliveries(Request $request): View
    {
        $this->denyWhenRestricted();
        $q = WebhookDelivery::with(['source', 'lead']);
        if ($outcome = $request->query('outcome')) {
            // The two tabs use the same rule as their counts: by the answer code, so the number on a tab always matches its list.
            match ($outcome) {
                'rejected' => $q->where('http_status', '>=', 400),
                'accepted' => $q->where('http_status', '<', 400),
                default => $q->where('outcome', $outcome),
            };
        }

        return view('logs.deliveries', [
            'deliveries' => \App\Support\Paging::guard($q->orderByDesc('created_at')->orderByDesc('id')->paginate(\App\Support\Paging::size())->withQueryString()),
            'accepted' => WebhookDelivery::where('http_status', '<', 400)->count(),
            'rejected' => WebhookDelivery::where('http_status', '>=', 400)->count(),
        ]);
    }

    public function outbox(Request $request): View
    {
        $this->denyWhenRestricted();
        $q = OutboxMessage::with('lead');
        if ($channel = $request->query('channel')) {
            $q->where('channel', $channel);
        }

        return view('logs.outbox', ['messages' => \App\Support\Paging::guard($q->orderByDesc('created_at')->orderByDesc('id')->paginate(\App\Support\Paging::size())->withQueryString())]);
    }

    /** These logs name leads and quote their messages, so a member who sees only their own leads may not read them. */
    private function denyWhenRestricted(): void
    {
        abort_if(app(\App\Support\RecordVisibility::class)->restricted(), 403, 'Ask a manager or an admin to look this up.');
    }
}