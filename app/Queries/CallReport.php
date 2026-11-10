<?php

namespace App\Queries;

use App\Models\CallRecord;
use Illuminate\Support\Collection;

/**
 * Call activity per lead owner over a period, for managers. Everything is counted from what the phone system reported and what people
 * recorded: "answered" is the provider's word, not proof of a conversation. The callback time of a missed incoming call is the gap to the next
 * outgoing call to the same lead; a missed call that was never called back is counted as waiting, not hidden.
 *
 * Calls are read one at a time (a cursor) with the owner, the next outgoing call and the score sums worked out by the database, so a long
 * period with many calls needs the same memory as a short one.
 */
class CallReport
{
    /** @return array{rows: Collection<int, array>, totals: array} */
    public function forDays(int $days): array
    {
        $since = now()->subDays($days - 1)->startOfDay();
        $when = 'COALESCE(call_records.started_at, call_records.created_at)';

        $calls = CallRecord::visible()->whereNotNull('call_records.lead_id')
            ->where(fn ($q) => $q->where('call_records.started_at', '>=', $since)->orWhere(fn ($q) => $q->whereNull('call_records.started_at')->where('call_records.created_at', '>=', $since)))
            ->whereIn('call_records.status', ['ended', 'missed', 'rejected', 'voicemail'])
            ->toBase()
            ->select('call_records.id', 'call_records.direction', 'call_records.status', 'call_records.answered_at', 'call_records.talk_seconds')
            ->selectRaw("(SELECT owners.name FROM leads JOIN owners ON owners.id = leads.owner_id WHERE leads.id = call_records.lead_id) AS owner_name")
            ->selectRaw("(SELECT COUNT(*) FROM call_scores WHERE call_scores.call_record_id = call_records.id) AS score_n")
            ->selectRaw("(SELECT COALESCE(SUM(call_scores.percent), 0) FROM call_scores WHERE call_scores.call_record_id = call_records.id) AS score_sum")
            ->selectRaw("CASE WHEN call_records.direction = 'inbound' AND call_records.status = 'missed' THEN (SELECT MIN(COALESCE(o.started_at, o.created_at)) FROM call_records o WHERE o.lead_id = call_records.lead_id AND o.direction = 'outbound' AND o.workspace_id = call_records.workspace_id AND COALESCE(o.started_at, o.created_at) > {$when}) END AS next_out")
            ->selectRaw("{$when} AS at");

        $acc = [];
        foreach ($calls->cursor() as $c) {
            $owner = $c->owner_name ?? 'Unassigned';
            $a = &$acc[$owner];
            $a ??= ['calls' => 0, 'inbound' => 0, 'outbound' => 0, 'answered' => 0, 'inbound_answered' => 0, 'missed' => 0, 'talk' => 0, 'back' => [], 'waiting' => 0, 'score_n' => 0, 'score_sum' => 0];
            $answered = $c->answered_at !== null || (int) ($c->talk_seconds ?? 0) > 0;

            $a['calls']++;
            $a['inbound'] += $c->direction === 'inbound' ? 1 : 0;
            $a['outbound'] += $c->direction === 'outbound' ? 1 : 0;
            if ($answered) {
                $a['answered']++;
                $a['talk'] += (int) $c->talk_seconds;
                $a['inbound_answered'] += $c->direction === 'inbound' ? 1 : 0;
            }
            if ($c->direction === 'inbound' && $c->status === 'missed') {
                $a['missed']++;
                if ($c->next_out) {
                    $a['back'][] = max(0, (int) (strtotime((string) $c->next_out) - strtotime((string) $c->at)));
                } else {
                    $a['waiting']++;
                }
            }
            $a['score_n'] += (int) $c->score_n;
            $a['score_sum'] += (float) $c->score_sum;
            unset($a);
        }

        $rows = collect($acc)->map(function (array $a, string $owner) {
            $times = collect($a['back'])->sort()->values();

            return [
                'owner' => $owner, 'calls' => $a['calls'], 'inbound' => $a['inbound'], 'outbound' => $a['outbound'],
                'answered' => $a['answered'], 'missed' => $a['missed'],
                'answer_rate' => $a['inbound'] > 0 ? (int) round($a['inbound_answered'] / $a['inbound'] * 100) : null,
                'talk_seconds' => $a['talk'], 'avg_talk' => $a['answered'] > 0 ? intdiv($a['talk'], $a['answered']) : null,
                'median_callback' => $times->isEmpty() ? null : $times[intdiv($times->count() - 1, 2)],
                'waiting' => $a['waiting'],
                'scored' => $a['score_n'], 'avg_score' => $a['score_n'] === 0 ? null : (int) round($a['score_sum'] / $a['score_n']),
            ];
        })->sortByDesc('calls')->values();

        return ['rows' => $rows, 'totals' => ['calls' => $rows->sum('calls'), 'missed' => $rows->sum('missed'), 'waiting' => $rows->sum('waiting'), 'talk_seconds' => $rows->sum('talk_seconds')]];
    }
}
