<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Support\ActionLine;
use Illuminate\View\View;

/**
 * The lead, one screen: who they are, how long they have waited, what to do now, and what has happened so far.
 * Everything else about a lead (meetings, follow-ups, temperature, CRM sync, owner changes) stays on the classic page, one link away.
 */
class LeadFocusController extends Controller
{
    public function __invoke(Lead $lead): View
    {
        $lead->load(['owner', 'source']);
        // Only the newest 30 items are read (30 more on request); a lead with thousands of messages must not slow its own page.
        $feedSize = max(30, min(300, (int) request()->query('feed', 30)));
        $feedTotal = $lead->events()->count() + $lead->messages()->count();
        $now = now();

        // SlaService clears the deadline after the second escalation; the lead is then the most overdue of all.
        $due = $lead->first_response_due_at ?? ($lead->first_response_at === null && (int) $lead->escalation_level >= 2 ? ($lead->escalated_at ?? $lead->received_at) : null);
        $waiting = $lead->first_response_at === null && $due !== null && ! $lead->isClosed();

        $feed = $lead->events()->reorder('id', 'desc')->limit($feedSize)->get()->map(fn ($e) => $e->type === 'note' ? [
            'kind' => 'note',
            'text' => (string) $e->message,
            'at' => $e->created_at,
            'meta' => 'Note by '.($e->meta['by'] ?? 'a teammate').(! empty($e->meta['mention']) ? ' · told '.$e->meta['mention'] : ''),
        ] : [
            // A first contact made in time is good news, so it is shown as a sent message, not as a warning.
            'kind' => preg_match('/made first contact.*within the deadline/i', (string) $e->message) ? 'out' : (preg_match('/\b(escalat\w*|deadline|first contact)\b/i', (string) $e->message) ? 'alert' : 'event'),
            'text' => \App\Support\HumanEvent::text((string) $e->message),
            'at' => $e->created_at,
        ])->concat($lead->messages()->reorder('id', 'desc')->limit($feedSize)->get()->map(function ($m) {
            $d = \App\Support\MessageStates::describe($m);

            return [
                // A message that did not go out is an alert, never a green "sent" bubble.
                'kind' => $m->direction === 'in' ? 'in' : ($d['problem'] ? 'alert' : 'out'),
                'text' => (string) $m->body,
                'at' => $m->created_at,
                'meta' => \App\Support\MessageStates::line($m),
                'auto' => $d['automatic'],
            ];
        }))->sortByDesc('at')->take($feedSize)->values();

        $followUps = $lead->followUps()->where('status', 'open')->orderBy('due_at')->limit(5)->get();
        $zone = TodayController::ZONES[strtoupper((string) $lead->country)] ?? null;
        $digits = preg_replace('/\D+/', '', (string) ($lead->phone_e164 ?: $lead->phone));

        return view('lead-focus', [
            'lead' => $lead,
            'waiting' => $waiting,
            'late' => $waiting && $due->lt($now),
            'dueMs' => $waiting ? $due->getTimestampMs() : null,
            'line' => ActionLine::for($lead, $due, $now),
            'feed' => $feed,
            'feedTotal' => $feedTotal,
            'feedSize' => $feedSize,
            'followUps' => $followUps,
            'hasChase' => $lead->followUps()->where('status', 'open')->where('stops_on_reply', true)->exists(),
            'timeZone' => app(\App\Support\WorkspaceTime::class)->zone(),
            'action' => $lead->phone ? 'Call' : 'Email',
            'href' => $lead->phone ? 'tel:'.preg_replace('/[^\d+]/', '', (string) ($lead->phone_e164 ?: $lead->phone)) : 'mailto:'.$lead->email,
            'waLink' => $lead->phone_e164 && $lead->consent !== false ? 'https://wa.me/'.ltrim((string) $lead->phone_e164, '+') : null,
            'localTime' => $zone ? $now->copy()->setTimezone($zone)->format('g:i A') : null,
            'reasons' => collect($lead->score_breakdown ?? [])->filter(fn ($l) => ($l['points'] ?? 0) > 0)->take(3)->values(),
        ]);
    }
}
