<?php

namespace App\Services\Engage;

use App\Models\Lead;
use App\Support\SqlDialect;

/** Speed-to-lead numbers, computed from stored leads only. */
class SlaMetrics
{
    /**
     * @return array{tracked:int,contacted:int,median_seconds:?int,met:int,breached:int,met_pct:?int,open_breached:int,pending:int,escalated:int}
     */
    public function summary(int $days = 14, ?int $sourceId = null): array
    {
        $since = now()->subDays($days - 1)->startOfDay();
        $summary = $this->summarise(Lead::visible()->where('received_at', '>=', $since)
            ->when($sourceId, fn ($q) => $q->where('lead_source_id', $sourceId)));

        // "Overdue now" is about today, whenever the lead arrived; "escalated" is counted by when it was escalated, not when the lead was received.
        $open = fn () => Lead::visible()->when($sourceId, fn ($q) => $q->where('lead_source_id', $sourceId));
        $summary['open_breached'] = $open()->whereNull('closed_at')->where('sla_status', 'breached')->whereNull('first_response_at')->count();
        $summary['escalated'] = $open()->where('escalated_at', '>=', $since)->count();

        return $summary;
    }

    /**
     * The same numbers for any set of leads, worked out inside the database: a few counts and one row for the middle value,
     * so a workspace with hundreds of thousands of leads costs the same memory as one with ten.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Lead>  $leads
     */
    public function summarise($leads): array
    {
        $tracked = (clone $leads)->whereIn('sla_status', ['pending', 'met', 'breached']);

        $row = (clone $tracked)->toBase()->selectRaw(implode(', ', [
            'COUNT(*) as tracked',
            SqlDialect::countIf('first_response_at IS NOT NULL').' as contacted',
            SqlDialect::countIf("sla_status = 'met'").' as met',
            SqlDialect::countIf("sla_status = 'breached'").' as breached',
            SqlDialect::countIf("sla_status = 'breached' AND first_response_at IS NULL AND closed_at IS NULL").' as open_breached',
            SqlDialect::countIf("sla_status = 'pending' AND first_response_at IS NULL AND closed_at IS NULL").' as pending',
            SqlDialect::countIf('escalation_level >= 1').' as escalated',
        ]))->first();

        $contacted = (int) $row->contacted;
        $median = null;
        if ($contacted > 0) {
            $secs = SqlDialect::seconds('received_at', 'first_response_at');
            $median = (int) (clone $tracked)->whereNotNull('first_response_at')->orderByRaw("ABS({$secs})")
                ->offset((int) floor(($contacted - 1) / 2))->limit(1)->selectRaw("ABS({$secs}) as secs")->value('secs');
        }
        $met = (int) $row->met;
        $breached = (int) $row->breached;

        return [
            'tracked' => (int) $row->tracked,
            'contacted' => $contacted,
            'median_seconds' => $median,
            'met' => $met,
            'breached' => $breached,
            'met_pct' => $met + $breached > 0 ? (int) round($met / ($met + $breached) * 100) : null,
            'open_breached' => (int) $row->open_breached,
            'pending' => (int) $row->pending,
            'escalated' => (int) $row->escalated,
        ];
    }

    /** "4 min", "1 h 05 min", "2 d 3 h": a response time people can read. */
    public static function human(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }
        if ($seconds < 90) {
            return $seconds.' s';
        }
        $minutes = (int) round($seconds / 60);
        if ($minutes < 60) {
            return $minutes.' min';
        }
        if ($minutes < 60 * 24) {
            return intdiv($minutes, 60).' h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT).' min';
        }

        return intdiv($minutes, 1440).' d '.intdiv($minutes % 1440, 60).' h';
    }
}
