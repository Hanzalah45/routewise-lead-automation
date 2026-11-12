<?php

namespace App\Services\Engage;

use App\Models\Deal;
use App\Models\Lead;
use App\Models\Owner;
use App\Support\SqlDialect;
use Illuminate\Support\Collection;

/**
 * The Monday report: where did enquiries go missing? Every lead that came in during the period lands in exactly ONE state, so the numbers
 * always add up:
 *   in_time        a person made first contact within the deadline
 *   late           a person made first contact, after the deadline
 *   waiting_late   nobody has made first contact and the deadline has passed
 *   waiting_ok     nobody has made first contact yet, the deadline has not passed
 *   untracked      no reply deadline was running for it (for example a lead typed in by hand)
 * "First contact" is only ever recorded by a person (a call, a message or an email they sent). The automatic first reply is never counted as one.
 * Money is the estimated value of open deals nobody has touched, per currency, never converted and never called lost revenue.
 * Only what the signed-in person may see is counted (Lead::visible, Deal::visible).
 */
class LeakageReport
{
    public const STALE_DEAL_DAYS = 14;

    public const NO_NEXT_STEP_DAYS = 3;

    private const SKIP = [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD];

    /** @return array<string,mixed> */
    public function build(int $days): array
    {
        $since = now()->subDays($days - 1)->startOfDay();
        $in = "'".implode("','", self::SKIP)."'";
        $base = fn () => Lead::visible()->whereNotIn('status', self::SKIP);

        $states = $this->states($base()->where('received_at', '>=', $since));
        $summary = app(SlaMetrics::class)->summarise($base()->where('received_at', '>=', $since));

        $overdueNow = $base()->whereNull('first_response_at')->where(fn ($q) => $q->where('sla_status', 'breached')->orWhere(fn ($w) => $w->whereNull('first_response_due_at')->where('escalation_level', '>=', 2)));
        $needsAttention = (clone $overdueNow)->with(['owner', 'source'])->orderBy('received_at')->limit(10)->get();

        $noNext = $this->noNextStep($base(), $since);

        return [
            'days' => $days,
            'since' => $since,
            'states' => $states,
            'total' => array_sum($states),
            'median_seconds' => $summary['median_seconds'],
            'escalated' => (int) $base()->where('received_at', '>=', $since)->where('escalation_level', '>=', 1)->count(),
            'recovered' => (int) $base()->where('received_at', '>=', $since)->where('escalation_level', '>=', 1)->whereNotNull('first_response_at')->count(),
            'overdue_now' => (int) (clone $overdueNow)->count(),
            'needs_attention' => $needsAttention,
            'no_next_step_total' => $noNext['total'],
            'no_next_step' => $noNext['leads'],
            'owners' => $this->byOwner($base()->where('received_at', '>=', $since)),
            'stale_deals' => $this->staleDeals(),
        ];
    }

    /** @return array{in_time:int,late:int,waiting_late:int,waiting_ok:int,untracked:int} */
    private function states($leads): array
    {
        $row = $leads->toBase()->selectRaw(implode(', ', [
            SqlDialect::countIf("first_response_at IS NOT NULL AND sla_status = 'met'").' as in_time',
            SqlDialect::countIf("first_response_at IS NOT NULL AND sla_status = 'breached'").' as late',
            SqlDialect::countIf("first_response_at IS NULL AND (sla_status = 'breached' OR (first_response_due_at IS NULL AND escalation_level >= 2))").' as waiting_late',
            SqlDialect::countIf("first_response_at IS NULL AND sla_status = 'pending'").' as waiting_ok',
            'COUNT(*) as everything',
        ]))->first();
        $counted = (int) $row->in_time + (int) $row->late + (int) $row->waiting_late + (int) $row->waiting_ok;

        return [
            'in_time' => (int) $row->in_time, 'late' => (int) $row->late, 'waiting_late' => (int) $row->waiting_late,
            'waiting_ok' => (int) $row->waiting_ok, 'untracked' => max(0, (int) $row->everything - $counted),
        ];
    }

    /** One row per lead owner (and one for leads nobody owns), with the same states. @return Collection<int,array<string,mixed>> */
    private function byOwner($leads): Collection
    {
        $rows = $leads->toBase()->groupBy('owner_id')->selectRaw(implode(', ', [
            'owner_id', 'COUNT(*) as total',
            SqlDialect::countIf("first_response_at IS NOT NULL AND sla_status = 'met'").' as in_time',
            SqlDialect::countIf("first_response_at IS NOT NULL AND sla_status = 'breached'").' as late',
            SqlDialect::countIf("first_response_at IS NULL AND (sla_status = 'breached' OR (first_response_due_at IS NULL AND escalation_level >= 2))").' as waiting_late',
        ]))->get();
        $names = Owner::whereIn('id', $rows->pluck('owner_id')->filter())->pluck('name', 'id');

        return $rows->map(fn ($r) => [
            'name' => $r->owner_id ? ($names[$r->owner_id] ?? 'A former owner') : 'Nobody (unassigned)',
            'total' => (int) $r->total, 'in_time' => (int) $r->in_time, 'late' => (int) $r->late, 'waiting_late' => (int) $r->waiting_late,
            'in_time_pct' => ($r->in_time + $r->late) > 0 ? (int) round($r->in_time / ($r->in_time + $r->late) * 100) : null,
        ])->sortByDesc(fn ($r) => $r['waiting_late'] * 1000 + $r['late'])->values();
    }

    /**
     * Someone made first contact, then nothing: no open follow-up, no meeting coming up, no recorded activity for a few days,
     * and the deal (if there is one) is not already won or lost.
     *
     * @return array{total:int,leads:Collection<int,Lead>}
     */
    private function noNextStep($base, $since): array
    {
        $cut = now()->subDays(self::NO_NEXT_STEP_DAYS);
        $q = $base->whereNotNull('first_response_at')->where('received_at', '>=', $since->copy()->min(now()->subDays(30)))
            ->whereNotExists(fn ($s) => $s->from('follow_ups')->whereColumn('follow_ups.lead_id', 'leads.id')->where('follow_ups.status', 'open'))
            ->whereNotExists(fn ($s) => $s->from('meetings')->whereColumn('meetings.lead_id', 'leads.id')->where('meetings.status', 'scheduled')->where('meetings.starts_at', '>=', now()))
            ->whereNotExists(fn ($s) => $s->from('lead_events')->whereColumn('lead_events.lead_id', 'leads.id')->where('lead_events.created_at', '>=', $cut))
            ->whereNotExists(fn ($s) => $s->from('deals')->whereColumn('deals.uuid', 'leads.crm_deal_id')->whereIn('deals.status', ['won', 'lost']));

        return ['total' => (int) (clone $q)->count(), 'leads' => (clone $q)->with('owner')->orderBy('first_response_at')->limit(10)->get()];
    }

    /** Open deals nobody has touched for two weeks, with their estimated value in each currency. @return array{count:int,without_value:int,by_currency:array<string,int>,deals:Collection<int,Deal>} */
    private function staleDeals(): array
    {
        $cut = now()->subDays(self::STALE_DEAL_DAYS);
        $q = Deal::visible()->where('status', 'open')->where('created_at', '<', $cut)
            ->whereNotExists(fn ($s) => $s->from('activities')->whereColumn('activities.deal_id', 'deals.id')->where('activities.created_at', '>=', $cut));

        $byCurrency = (clone $q)->whereNotNull('amount_cents')->toBase()->groupBy('currency')->selectRaw('currency, SUM(amount_cents) as cents')->pluck('cents', 'currency')->map(fn ($c) => (int) $c)->all();

        return [
            'count' => (int) (clone $q)->count(),
            'without_value' => (int) (clone $q)->whereNull('amount_cents')->count(),
            'by_currency' => $byCurrency,
            'deals' => (clone $q)->orderBy('created_at')->limit(8)->get(),
        ];
    }
}
