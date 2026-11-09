<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Owner;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Today: who needs a response right now, most urgent first. One list, one action per lead.
 * The clocks run in the browser from the deadline the server sends; nothing here is a guess.
 */
class TodayController extends Controller
{
    /** Country code to a representative time zone. An estimate until a lead's own zone is confirmed. */
    public const ZONES = [
        'US' => 'America/New_York', 'CA' => 'America/Toronto', 'GB' => 'Europe/London', 'IE' => 'Europe/Dublin',
        'AE' => 'Asia/Dubai', 'SA' => 'Asia/Riyadh', 'QA' => 'Asia/Qatar', 'KW' => 'Asia/Kuwait', 'PK' => 'Asia/Karachi',
        'IN' => 'Asia/Kolkata', 'AU' => 'Australia/Sydney', 'NZ' => 'Pacific/Auckland', 'DE' => 'Europe/Berlin',
        'FR' => 'Europe/Paris', 'ES' => 'Europe/Madrid', 'IT' => 'Europe/Rome', 'NL' => 'Europe/Amsterdam',
        'BR' => 'America/Sao_Paulo', 'MX' => 'America/Mexico_City', 'ZA' => 'Africa/Johannesburg', 'NG' => 'Africa/Lagos',
        'EG' => 'Africa/Cairo', 'TR' => 'Europe/Istanbul', 'SG' => 'Asia/Singapore', 'PH' => 'Asia/Manila',
    ];

    public function __invoke(Request $request): View
    {
        $user = auth()->user();
        $base = Lead::query()->visible()->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD]);

        $waiting = (clone $base)
            ->whereNull('first_response_at')
            // A lead that escalated twice has no deadline any more (SlaService clears it) but nobody has answered: it is the most overdue of all.
            ->where(fn ($q) => $q->whereNotNull('first_response_due_at')->orWhere('escalation_level', '>=', 2));
        $waitingTotal = (clone $waiting)->count();

        $q = trim((string) $request->query('q', ''));
        $owner = (string) $request->query('owner', '');
        $source = (string) $request->query('source', '');
        $when = in_array($request->query('when'), ['overdue', 'soon', 'later'], true) ? $request->query('when') : '';
        $filtering = $q !== '' || $owner !== '' || $source !== '' || $when !== '';

        $queue = (clone $waiting)
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_substr($q, 0, 80)).'%';
                $w->where(fn ($x) => $x->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('company', 'like', $like));
            })
            ->when($owner === 'none', fn ($w) => $w->whereNull('owner_id'))
            ->when(ctype_digit($owner), fn ($w) => $w->where('owner_id', (int) $owner))
            ->when(ctype_digit($source), fn ($w) => $w->where('lead_source_id', (int) $source))
            ->whereNull('first_response_at')
            // A lead that escalated twice has no deadline any more (SlaService clears it) but nobody has answered: it is the most overdue of all.
            ->where(fn ($q) => $q->whereNotNull('first_response_due_at')->orWhere('escalation_level', '>=', 2))
            ->with(['owner', 'source', 'events'])
            ->orderByRaw('first_response_due_at is not null, first_response_due_at')
            ->limit(100)
            ->get()
            ->map(fn (Lead $lead) => [
                'lead' => $lead,
                'due_ms' => ($lead->first_response_due_at ?? $lead->escalated_at ?? $lead->received_at ?? now())->getTimestampMs(),
                'zone' => self::ZONES[strtoupper((string) $lead->country)] ?? null,
                'action' => $lead->phone ? 'Call' : ($lead->email ? 'Email' : 'Open'),
                'needs_person' => $lead->status === Lead::STATUS_DEAD || $lead->owner_id === null,
            ]);

        // Time-based filter: overdue now, due within five minutes, or comfortably later.
        $nowMs = now()->getTimestampMs();
        if ($when !== '') {
            $queue = $queue->filter(fn ($row) => match ($when) {
                'overdue' => $row['due_ms'] < $nowMs,
                'soon' => $row['due_ms'] >= $nowMs && $row['due_ms'] < $nowMs + 300000,
                default => $row['due_ms'] >= $nowMs + 300000,
            })->values();
        }

        $top = $queue->first();

        return view('today', [
            'queue' => $queue,
            'filtering' => $filtering,
            'zone' => app(\App\Support\WorkspaceTime::class)->zone(),
            'zoneLabel' => now(app(\App\Support\WorkspaceTime::class)->zone())->format('T (P)'),
            'waitingTotal' => $waitingTotal,
            'owners' => Owner::orderBy('name')->get(),
            'sources' => LeadSource::orderBy('name')->get(),
            'actionLine' => $top ? $this->headline($top) : null,
            'overdue' => $queue->filter(fn ($row) => $row['due_ms'] < now()->getTimestampMs())->count(),
            'contactedToday' => (clone $base)->where('first_response_at', '>=', now()->startOfDay())->count(),
            'firstName' => explode(' ', trim((string) $user->name))[0] ?: 'there',
        ]);
    }

    /** The one sentence under the title: the longest wait, by full name, who owns it, what to do. */
    private function headline(array $top): string
    {
        $lead = $top['lead'];
        $due = \Illuminate\Support\Carbon::createFromTimestampMs($top['due_ms']);
        $mins = (int) max(0, floor(abs($due->diffInSeconds(now(), false)) / 60));
        $span = $mins >= 1440 ? intdiv($mins, 1440).'d '.intdiv($mins % 1440, 60).'h' : ($mins >= 60 ? intdiv($mins, 60).'h '.($mins % 60).'m' : $mins.'m');
        $owner = $lead->owner?->name ? 'Owner: '.$lead->owner->name.'.' : 'Nobody owns this lead yet.';
        $lead_ = $lead->fullName();

        return $due->lt(now())
            ? "Longest wait: {$lead_}, {$span} past the deadline. {$owner} {$top['action']} first."
            : "Next deadline: {$lead_}, {$span} left to reply. {$owner} {$top['action']} first.";
    }
}
