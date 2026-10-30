<?php

namespace App\Queries;

use App\Models\CallRecord;
use App\Models\CallScore;
use Illuminate\Support\Collection;

/**
 * Call activity per lead owner over a period, for managers. Everything is counted from what the phone system reported and what people
 * recorded: "answered" is the provider's word, not proof of a conversation. The callback time of a missed incoming call is the gap to the next
 * outgoing call to the same lead; a missed call that was never called back is counted as waiting, not hidden.
 */
class CallReport
{
    /** @return array{rows: Collection<int, array>, totals: array} */
    public function forDays(int $days): array
    {
        $since = now()->subDays($days - 1)->startOfDay();
        $calls = CallRecord::visible()->whereNotNull('lead_id')->where(fn ($q) => $q->where('started_at', '>=', $since)->orWhere(fn ($q) => $q->whereNull('started_at')->where('created_at', '>=', $since)))
            ->whereIn('status', ['ended', 'missed', 'rejected', 'voicemail'])->with('lead.owner')->get();
        $scores = CallScore::whereIn('call_record_id', $calls->pluck('id'))->get()->groupBy('call_record_id');
        $outgoing = CallRecord::visible()->whereIn('lead_id', $calls->pluck('lead_id')->unique())->where('direction', 'outbound')->get(['lead_id', 'started_at', 'created_at'])->groupBy('lead_id');

        $rows = $calls->groupBy(fn (CallRecord $c) => $c->lead?->owner?->name ?? 'Unassigned')->map(function (Collection $set, string $owner) use ($scores, $outgoing) {
            $inbound = $set->where('direction', 'inbound');
            $missed = $inbound->where('status', 'missed');
            $answered = $set->filter(fn (CallRecord $c) => $c->wasAnswered());
            $talk = (int) $answered->sum('talk_seconds');
            $back = $missed->map(function (CallRecord $c) use ($outgoing) {
                $at = $c->started_at ?? $c->created_at;
                $next = ($outgoing[$c->lead_id] ?? collect())->map(fn ($o) => $o->started_at ?? $o->created_at)->filter(fn ($t) => $t->gt($at))->min();

                return $next ? (int) $at->diffInSeconds($next) : null;
            });
            $times = $back->filter(fn ($s) => $s !== null)->sort()->values();
            $mine = $set->flatMap(fn (CallRecord $c) => $scores[$c->id] ?? collect());

            return [
                'owner' => $owner, 'calls' => $set->count(), 'inbound' => $inbound->count(), 'outbound' => $set->where('direction', 'outbound')->count(),
                'answered' => $answered->count(), 'missed' => $missed->count(),
                'answer_rate' => $inbound->count() > 0 ? (int) round($inbound->filter(fn (CallRecord $c) => $c->wasAnswered())->count() / $inbound->count() * 100) : null,
                'talk_seconds' => $talk, 'avg_talk' => $answered->count() > 0 ? intdiv($talk, $answered->count()) : null,
                'median_callback' => $times->isEmpty() ? null : $times[intdiv($times->count() - 1, 2)],
                'waiting' => $back->filter(fn ($s) => $s === null)->count(),
                'scored' => $mine->count(), 'avg_score' => $mine->isEmpty() ? null : (int) round($mine->avg('percent')),
            ];
        })->sortByDesc('calls')->values();

        return ['rows' => $rows, 'totals' => ['calls' => $rows->sum('calls'), 'missed' => $rows->sum('missed'), 'waiting' => $rows->sum('waiting'), 'talk_seconds' => $rows->sum('talk_seconds')]];
    }
}
