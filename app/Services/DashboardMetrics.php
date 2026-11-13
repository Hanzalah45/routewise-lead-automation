<?php

namespace App\Services;

use App\Models\CrmSyncAttempt;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Support\SqlDialect;
use Illuminate\Support\Carbon;

/** Numbers for the dashboard. Everything is computed from stored leads, nothing is estimated. */
class DashboardMetrics
{
    public const DAYS = 14;

    private Carbon $localStart;

    private int $offset = 0;

    /** @return array<string,mixed> */
    public function build(): array
    {
        // Days and "today" are the workspace's days, not the server's: a lead at 02:00 in Karachi belongs to that Karachi day.
        $zone = app(\App\Support\WorkspaceTime::class)->zone();
        $this->localStart = now($zone)->subDays(self::DAYS - 1)->startOfDay();
        $this->offset = $this->localStart->offset;
        $since = $this->localStart->copy()->utc();
        $recent = Lead::visible()->where('received_at', '>=', $since);

        // All the headline counts in one pass over the window.
        $skip = "'".implode("','", [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD])."'";
        $c = (clone $recent)->toBase()->selectRaw(implode(', ', [
            'COUNT(*) as received',
            SqlDialect::countIf("status NOT IN ({$skip})").' as qualified',
            SqlDialect::countIf("owner_id IS NOT NULL AND status NOT IN ({$skip})").' as routed',
            SqlDialect::countIf("status = '".Lead::STATUS_SYNCED."'").' as synced',
            SqlDialect::countIf("tier = 'hot' AND status NOT IN ({$skip})").' as hot',
            SqlDialect::countIf("received_at >= '".now($zone)->startOfDay()->utc()->toDateTimeString()."'").' as today',
            SqlDialect::countIf("status IN ('".Lead::STATUS_SYNCED."','".Lead::STATUS_RETRYING."','".Lead::STATUS_DEAD."')").' as attempted',
        ]))->first();
        [$received, $qualified, $routed, $synced, $hot, $attempted] = [(int) $c->received, (int) $c->qualified, (int) $c->routed, (int) $c->synced, (int) $c->hot, (int) $c->attempted];

        // The middle value is found in the database (count, then the one row in the middle), never by loading every synced lead.
        $syncedQuery = (clone $recent)->where('status', Lead::STATUS_SYNCED)->whereNotNull('synced_at');
        $seconds = SqlDialect::seconds('received_at', 'synced_at');
        // Everything that needs a person, counted in one pass (the list below it loads only six).
        $needs = Lead::visible()->toBase()->selectRaw(implode(', ', [
            SqlDialect::countIf("status = '".Lead::STATUS_DEAD."'").' as dead',
            SqlDialect::countIf("status = '".Lead::STATUS_RETRYING."'").' as retrying',
            SqlDialect::countIf("status = '".Lead::STATUS_HELD."'").' as held',
            SqlDialect::countIf("owner_id IS NULL AND status IN ('".Lead::STATUS_ROUTED."','".Lead::STATUS_SYNCED."')").' as unowned',
            SqlDialect::countIf("status IN ('".Lead::STATUS_DEAD."','".Lead::STATUS_RETRYING."','".Lead::STATUS_HELD."') OR (owner_id IS NULL AND status IN ('".Lead::STATUS_ROUTED."','".Lead::STATUS_SYNCED."'))").' as total',
        ]))->first();
        $n = (clone $syncedQuery)->count();
        $mid = $n === 0 ? null : (clone $syncedQuery)->orderByRaw("ABS($seconds)")->offset((int) floor(($n - 1) / 2))->limit(1)->selectRaw("ABS($seconds) as secs")->value('secs');
        $median = $mid === null ? null : (int) $mid;

        return [
            'kpis' => [
                'received' => $received,
                'received_today' => (int) $c->today,
                'hot' => $hot,
                'hot_rate' => $qualified > 0 ? round($hot / $qualified * 100) : 0,
                'sync_rate' => $attempted > 0 ? round($synced / $attempted * 100, 1) : null,
                'synced' => $synced,
                'median_seconds' => $median,
                'attention' => $needs->total,
            ],
            'series' => $series = $this->series($since),
            'spark' => [
                'received' => array_column($series, 'total'),
                'hot' => array_column($series, 'hot'),
                'synced' => $this->syncedPerDay($since),
            ],
            'attentionBreakdown' => [
                'dead' => (int) $needs->dead, 'retrying' => (int) $needs->retrying, 'held' => (int) $needs->held, 'unowned' => (int) $needs->unowned,
            ],
            'funnel' => [
                ['label' => 'Received', 'value' => $received],
                ['label' => 'Qualified', 'value' => $qualified, 'note' => 'not spam, duplicate or held'],
                ['label' => 'Routed to an owner', 'value' => $routed],
                ['label' => 'Saved in the CRM', 'value' => $synced],
            ],
            'sla' => app(\App\Services\Engage\SlaMetrics::class)->summary(self::DAYS),
            'tiers' => $this->tiers($series),
            'sources' => $this->sources($since),
            'attempts' => $this->attempts(),
            'attention' => $this->attention()->limit(6)->get(),
        ];
    }

    /** @return list<array{date:Carbon,hot:int,warm:int,cold:int,other:int,total:int}> */
    private function series(Carbon $since): array
    {
        // Per-day counts come from the database (one grouped query), never from loading every lead of the window.
        $day = SqlDialect::day('received_at', $this->offset);
        $rows = Lead::visible()->where('received_at', '>=', $since)->toBase()->groupBy(\Illuminate\Support\Facades\DB::raw($day))->selectRaw(implode(', ', [
            "{$day} as d", 'COUNT(*) as total',
            SqlDialect::countIf("tier = 'hot'").' as hot', SqlDialect::countIf("tier = 'warm'").' as warm',
            SqlDialect::countIf("tier = 'cold'").' as cold', SqlDialect::countIf("tier = 'spam'").' as other',
        ]))->get()->keyBy('d');

        $days = [];
        for ($i = 0; $i < self::DAYS; $i++) {
            $date = $this->localStart->copy()->addDays($i);
            $r = $rows->get($date->format('Y-m-d'));
            $days[] = [
                'date' => $date,
                'hot' => (int) ($r->hot ?? 0), 'warm' => (int) ($r->warm ?? 0), 'cold' => (int) ($r->cold ?? 0), 'other' => (int) ($r->other ?? 0),
                'total' => (int) ($r->total ?? 0),
            ];
        }

        return $days;
    }

    /** @return list<int> leads saved to the CRM per day, oldest first */
    private function syncedPerDay(Carbon $since): array
    {
        $day = SqlDialect::day('synced_at', $this->offset);
        $rows = Lead::visible()->whereNotNull('synced_at')->where('synced_at', '>=', $since)->toBase()->groupBy(\Illuminate\Support\Facades\DB::raw($day))
            ->selectRaw("{$day} as d, COUNT(*) as c")->pluck('c', 'd');

        return collect(range(0, self::DAYS - 1))->map(fn ($i) => (int) ($rows[$this->localStart->copy()->addDays($i)->format('Y-m-d')] ?? 0))->all();
    }

    /** @return array<string,int> */
    private function tiers(array $series): array
    {
        // The per-day series already counted every tier of this same window; adding it up saves another pass over the leads.
        $days = collect($series);

        return ['hot' => (int) $days->sum('hot'), 'warm' => (int) $days->sum('warm'), 'cold' => (int) $days->sum('cold'), 'spam' => (int) $days->sum('other')];
    }

    /** @return list<array{name:string,count:int,hot:int}> */
    private function sources(Carbon $since): array
    {
        $totals = Lead::visible()->where('received_at', '>=', $since)->toBase()->groupBy('lead_source_id')
            ->selectRaw('lead_source_id, COUNT(*) as c, '.SqlDialect::countIf("tier = 'hot'").' as hot')->get()->keyBy('lead_source_id');

        return LeadSource::orderBy('name')->get()->map(fn ($s) => [
            'name' => $s->name,
            'count' => (int) ($totals->get($s->id)->c ?? 0),
            'hot' => (int) ($totals->get($s->id)->hot ?? 0),
        ])->sortByDesc('count')->values()->all();
    }

    /** @return array{success:int,retry:int,failed:int} CRM calls in the last 24 hours */
    private function attempts(): array
    {
        $rows = CrmSyncAttempt::whereIn('lead_id', Lead::query()->select('id'))->where('created_at', '>=', now()->subDay())->selectRaw('outcome, count(*) c')->groupBy('outcome')->pluck('c', 'outcome');

        return ['success' => (int) ($rows['success'] ?? 0), 'retry' => (int) ($rows['retry'] ?? 0), 'failed' => (int) ($rows['permanent_failure'] ?? 0)];
    }

    /** Leads that need a person: dead CRM syncs, retries waiting, no owner, no consent. A query, so callers count or take a few without loading all. */
    public function attention()
    {
        return Lead::visible()->with('owner')
            ->where(fn ($q) => $q->whereIn('status', [Lead::STATUS_DEAD, Lead::STATUS_RETRYING, Lead::STATUS_HELD])
                ->orWhere(fn ($w) => $w->whereNull('owner_id')->whereIn('status', [Lead::STATUS_ROUTED, Lead::STATUS_SYNCED])))
            ->orderByRaw("case status when 'dead' then 0 when 'retrying' then 1 when 'held' then 2 else 3 end")
            ->orderByDesc('received_at');
    }
}
