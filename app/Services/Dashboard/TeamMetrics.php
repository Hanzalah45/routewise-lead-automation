<?php

namespace App\Services\Dashboard;

use App\Models\Deal;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Owner;
use App\Models\Pipeline;
use App\Support\SqlDialect;

/**
 * How the whole team is doing, for people who may read every lead (the controller does not show this to anyone else).
 * Counted from stored records only; every query goes through the workspace scope and visible().
 */
class TeamMetrics
{
    private const SKIP = [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD];

    /** @return array<string,mixed> */
    public function build(): array
    {
        $days = new Days(14);

        return [
            'days' => $days,
            'received' => $days->perDay(Lead::visible()->whereNotIn('status', self::SKIP), 'received_at'),
            'answered' => $days->perDay(Lead::visible(), 'first_response_at'),
            'people' => $this->people($days),
            'stages' => $this->stages(),
            'outcomes' => $this->outcomes(),
        ];
    }

    /** One row per lead owner: what they were given in the window, and what is still waiting on them now. */
    private function people(Days $days): array
    {
        $secs = SqlDialect::seconds('received_at', 'first_response_at');
        $given = Lead::visible()->where('received_at', '>=', $days->since())->whereNotNull('owner_id')->whereNotIn('status', self::SKIP)->toBase()->groupBy('owner_id')
            ->selectRaw(implode(', ', [
                'owner_id', 'COUNT(*) as given',
                SqlDialect::countIf('first_response_at IS NOT NULL').' as answered',
                SqlDialect::countIf("sla_status = 'met'").' as met',
                SqlDialect::countIf("sla_status = 'breached'").' as breached',
                "AVG(CASE WHEN first_response_at IS NOT NULL THEN ABS({$secs}) END) as seconds",
            ]))->get()->keyBy('owner_id');
        $overdue = Lead::visible()->whereNull('first_response_at')->whereNull('closed_at')->where('sla_status', 'breached')->toBase()
            ->groupBy('owner_id')->selectRaw('owner_id, COUNT(*) as c')->pluck('c', 'owner_id');
        $late = FollowUp::where('status', 'open')->where('due_at', '<', now())->whereIn('lead_id', Lead::visible()->select('id'))->toBase()
            ->groupBy('owner_id')->selectRaw('owner_id, COUNT(*) as c')->pluck('c', 'owner_id');
        $open = Deal::visible()->where('status', 'open')->toBase()->groupBy('owner_id')->selectRaw('owner_id, COUNT(*) as c')->pluck('c', 'owner_id');
        $won = Deal::visible()->where('status', 'won')->where('closed_at', '>=', now()->subDays(30))->toBase()->groupBy('owner_id')->selectRaw('owner_id, COUNT(*) as c')->pluck('c', 'owner_id');

        return Owner::orderBy('name')->get()->map(function (Owner $o) use ($given, $overdue, $late, $open, $won) {
            $g = $given->get($o->id);
            $decided = (int) ($g->met ?? 0) + (int) ($g->breached ?? 0);

            return [
                'id' => $o->id, 'name' => $o->name, 'active' => $o->active,
                'given' => (int) ($g->given ?? 0), 'answered' => (int) ($g->answered ?? 0),
                'within' => $decided > 0 ? (int) round($g->met / $decided * 100) : null,
                'seconds' => isset($g->seconds) ? (int) round($g->seconds) : null,
                'overdue' => (int) ($overdue[$o->id] ?? 0), 'late_follow_ups' => (int) ($late[$o->id] ?? 0),
                'open_deals' => (int) ($open[$o->id] ?? 0), 'won' => (int) ($won[$o->id] ?? 0),
            ];
        })->filter(fn (array $p) => $p['active'] || $p['given'] || $p['overdue'] || $p['open_deals'])->sortByDesc('given')->values()->all();
    }

    /** Open deals in each open stage of the default pipeline, with their value per currency. */
    private function stages(): array
    {
        $pipeline = Pipeline::with('stages')->orderByDesc('is_default')->orderBy('id')->first();
        if (! $pipeline) {
            return [];
        }
        $rows = Deal::visible()->where('pipeline_id', $pipeline->id)->toBase()->groupBy('stage_id', 'currency')
            ->selectRaw('stage_id, currency, COUNT(*) as c, SUM(amount_cents) as cents')->get()->groupBy('stage_id');

        return $pipeline->stages->sortBy('position')->map(function ($stage) use ($rows) {
            $mine = $rows->get($stage->id, collect());

            return [
                'label' => $stage->name,
                'value' => (int) $mine->sum('c'),
                'note' => $mine->filter(fn ($r) => $r->cents > 0)->map(fn ($r) => $r->currency.' '.number_format($r->cents / 100))->implode(', '),
                'color' => match ($stage->kind) { 'won' => 'bg-ok', 'lost' => 'bg-ink-3', default => 'bg-chart-1' },
            ];
        })->values()->all();
    }

    /** Why enquiries were closed in the last 30 days, and the meetings held. */
    private function outcomes(): array
    {
        $since = now()->subDays(30);
        $closed = Lead::visible()->whereNotNull('closed_at')->where('closed_at', '>=', $since)->toBase()->groupBy('closed_reason')
            ->selectRaw('closed_reason, COUNT(*) as c')->pluck('c', 'closed_reason');
        $meetings = Meeting::visible()->where('starts_at', '>=', $since)->toBase()->groupBy('status')
            ->selectRaw('status, COUNT(*) as c')->pluck('c', 'status');

        return [
            'closed' => collect($closed)->map(fn ($count, $reason) => ['label' => __(Lead::closeLabel($reason)), 'value' => (int) $count])->sortByDesc('value')->values()->all(),
            'meetings' => collect(Meeting::STATUSES)->map(fn (string $label, string $key) => ['label' => __($label), 'value' => (int) ($meetings[$key] ?? 0)])
                ->filter(fn (array $m) => $m['value'] > 0)->values()->all(),
        ];
    }
}
