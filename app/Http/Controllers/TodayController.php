<?php

namespace App\Http\Controllers;

use App\Models\Lead;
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

    public function __invoke(): View
    {
        $user = auth()->user();
        $base = Lead::query()->visible()->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD]);

        $queue = (clone $base)
            ->whereNull('first_response_at')
            // A lead that escalated twice has no deadline any more (SlaService clears it) but nobody has answered: it is the most overdue of all.
            ->where(fn ($q) => $q->whereNotNull('first_response_due_at')->orWhere('escalation_level', '>=', 2))
            ->with(['owner', 'source', 'events'])
            ->orderByRaw('first_response_due_at is not null, first_response_due_at')
            ->limit(40)
            ->get()
            ->map(fn (Lead $lead) => [
                'lead' => $lead,
                'due_ms' => ($lead->first_response_due_at ?? $lead->escalated_at ?? $lead->received_at ?? now())->getTimestampMs(),
                'zone' => self::ZONES[strtoupper((string) $lead->country)] ?? null,
                'action' => $lead->phone ? 'Call' : 'Email',
                'needs_person' => $lead->status === Lead::STATUS_DEAD || $lead->owner_id === null,
            ]);

        $top = $queue->first();

        return view('today', [
            'queue' => $queue,
            'actionLine' => $top ? \App\Support\ActionLine::for($top['lead'], \Illuminate\Support\Carbon::createFromTimestampMs($top['due_ms'])) : null,
            'overdue' => $queue->filter(fn ($row) => $row['due_ms'] < now()->getTimestampMs())->count(),
            'contactedToday' => (clone $base)->where('first_response_at', '>=', now()->startOfDay())->count(),
            'firstName' => explode(' ', trim((string) $user->name))[0] ?: 'there',
        ]);
    }
}
