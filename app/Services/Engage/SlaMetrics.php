<?php

namespace App\Services\Engage;

use App\Models\Lead;
use Illuminate\Support\Collection;

/** Speed-to-lead numbers, computed from stored leads only. */
class SlaMetrics
{
    /**
     * @return array{tracked:int,contacted:int,median_seconds:?int,met:int,breached:int,met_pct:?int,open_breached:int,pending:int,escalated:int}
     */
    public function summary(int $days = 14, ?int $sourceId = null): array
    {
        $leads = Lead::visible()->where('received_at', '>=', now()->subDays($days - 1)->startOfDay())
            ->when($sourceId, fn ($q) => $q->where('lead_source_id', $sourceId))
            ->whereIn('sla_status', ['pending', 'met', 'breached'])
            ->get(['received_at', 'first_response_at', 'sla_status', 'escalation_level']);

        return $this->summarise($leads);
    }

    /** @param  Collection<int,Lead>  $leads */
    public function summarise(Collection $leads): array
    {
        $met = $leads->where('sla_status', 'met')->count();
        $breached = $leads->where('sla_status', 'breached')->count();
        $times = $leads->filter(fn ($l) => $l->first_response_at !== null)
            ->map(fn ($l) => (int) $l->received_at->diffInSeconds($l->first_response_at, true))->sort()->values();

        return [
            'tracked' => $leads->count(),
            'contacted' => $times->count(),
            'median_seconds' => $times->isEmpty() ? null : $times[(int) floor(($times->count() - 1) / 2)],
            'met' => $met,
            'breached' => $breached,
            'met_pct' => $met + $breached > 0 ? (int) round($met / ($met + $breached) * 100) : null,
            'open_breached' => $leads->where('sla_status', 'breached')->whereNull('first_response_at')->count(),
            'pending' => $leads->where('sla_status', 'pending')->whereNull('first_response_at')->count(),
            'escalated' => $leads->where('escalation_level', '>=', 1)->count(),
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
