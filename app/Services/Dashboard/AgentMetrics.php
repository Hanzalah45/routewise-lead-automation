<?php

namespace App\Services\Dashboard;

use App\Models\Deal;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Owner;
use App\Services\Engage\SlaMetrics;

/** One lead owner's own figures. The controller decides whose may be looked at; visible() still applies underneath. */
class AgentMetrics
{
    private const SKIP = [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD];

    public function __construct(private readonly SlaMetrics $sla) {}

    /** @return array<string,mixed> */
    public function build(Owner $owner): array
    {
        $days = new Days(14);
        $mine = fn () => Lead::visible()->where('owner_id', $owner->id)->whereNotIn('status', self::SKIP);
        $waiting = fn () => $mine()->whereNull('first_response_at')->whereNull('closed_at');
        $followUps = fn () => FollowUp::where('owner_id', $owner->id)->where('status', 'open')->whereIn('lead_id', Lead::visible()->select('id'));
        $window = $mine()->where('received_at', '>=', $days->since());
        $tiers = (clone $window)->toBase()->groupBy('tier')->selectRaw('tier, COUNT(*) as c')->pluck('c', 'tier');
        $deals = fn (string $status) => Deal::visible()->where('owner_id', $owner->id)->where('status', $status);

        return [
            'owner' => $owner,
            'days' => $days,
            'stats' => [
                'waiting' => $waiting()->count(),
                'overdue' => $waiting()->where('sla_status', 'breached')->count(),
                'given' => (clone $window)->count(),
                'late_follow_ups' => $followUps()->where('due_at', '<', now())->count(),
                'open_deals' => $deals('open')->count(),
                'won' => $deals('won')->where('closed_at', '>=', now()->subDays(30))->count(),
            ],
            'speed' => $this->sla->summarise((clone $window)),
            'given_per_day' => $days->perDay($mine(), 'received_at'),
            'answered_per_day' => $days->perDay($mine(), 'first_response_at'),
            'tiers' => [
                ['label' => __('Hot'), 'value' => (int) ($tiers['hot'] ?? 0), 'color' => 'bg-late'],
                ['label' => __('Warm'), 'value' => (int) ($tiers['warm'] ?? 0), 'color' => 'bg-warn'],
                ['label' => __('Cold'), 'value' => (int) ($tiers['cold'] ?? 0), 'color' => 'bg-ink-3'],
            ],
            // The one that has waited longest against its deadline comes first.
            'queue' => $waiting()->orderByRaw('first_response_due_at IS NULL')->orderBy('first_response_due_at')->limit(8)->get(),
            'follow_ups' => $followUps()->with('lead')->orderBy('due_at')->limit(8)->get(),
            'meetings' => Meeting::visible()->with('lead')->where('owner_id', $owner->id)->where('status', 'scheduled')
                ->where('starts_at', '>=', now())->orderBy('starts_at')->limit(5)->get(),
        ];
    }
}
