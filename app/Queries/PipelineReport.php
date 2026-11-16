<?php

namespace App\Queries;

use App\Models\Deal;
use App\Support\DealValue;
use Illuminate\Support\Collection;

/**
 * Numbers about the sales pipeline, computed from this workspace's deals only.
 *
 * Amounts are whole minor units summed per currency and never converted. Every figure keeps three things apart: confirmed amounts,
 * estimated amounts, and deals whose amount is not set (counted, never summed, never treated as zero). See DealValue.
 *
 * The weighted forecast is amount times the stage's win probability. Those probabilities are the workspace's own settings, so it is a
 * way to read the pipeline, not a prediction. It is a separate figure from won revenue, which only counts deals that were actually won.
 * Each total can be traced to its deals: the deal list on the board uses the same stages and the same owner.
 */
class PipelineReport
{
    public const STALLED_DAYS = 14;

    /** Most deals the report reads at once. A workspace with more shows a notice instead of quietly using part of its data. */
    public const MAX_DEALS = 5000;

    private function max(): int
    {
        return (int) config('routewise.report_max_deals', self::MAX_DEALS);
    }

    /** @return array<string,mixed> */
    public function build(int $days): array
    {
        $since = now()->subDays($days);
        $openTotal = Deal::visible()->where('status', 'open')->count();
        $closedTotal = Deal::visible()->whereIn('status', ['won', 'lost'])->where('closed_at', '>=', $since)->count();
        $open = Deal::visible()->with(['stage', 'owner'])->withMax('activities', 'created_at')->where('status', 'open')->orderByDesc('id')->limit($this->max())->get()->reverse()->values();
        $closed = Deal::visible()->with(['contact', 'owner'])->whereIn('status', ['won', 'lost'])->where('closed_at', '>=', $since)->orderByDesc('id')->limit($this->max())->get()->reverse()->values();

        return [
            'days' => $days,
            'capped' => ($openTotal > $this->max() || $closedTotal > $this->max()) ? ['limit' => $this->max(), 'open' => $openTotal, 'closed' => $closedTotal] : null,
            'open' => $this->openSummary($open),
            'forecast' => $this->forecast($open),
            'results' => $this->results($closed),
            'stalled' => $this->stalled($open),
            'bySource' => $this->bySource($since, $closed),
            'byOwner' => $this->byOwner($open, $closed),
        ];
    }

    /** @return array<string,mixed> */
    private function openSummary(Collection $open): array
    {
        $stages = $open->groupBy('stage_id')->map(fn (Collection $deals) => [
            'name' => $deals->first()->stage->name, 'position' => $deals->first()->stage->position, 'probability' => $deals->first()->stage->probability,
            'count' => $deals->count(), 'totals' => DealValue::byCurrency($deals->whereNotNull('amount_cents')), 'value' => DealValue::summarise($deals),
        ])->sortBy('position')->values()->all();

        return [
            'count' => $open->count(), 'totals' => DealValue::byCurrency($open->whereNotNull('amount_cents')), 'weighted' => DealValue::weighted($open),
            'value' => DealValue::summarise($open), 'stages' => $stages,
        ];
    }

    /** Open deals by the month they are expected to close, plus those already past their date and those with no date. */
    private function forecast(Collection $open): array
    {
        $today = now()->startOfDay();
        $buckets = [];
        foreach ($open as $deal) {
            $key = match (true) {
                $deal->expected_close_on === null => 'none',
                $deal->expected_close_on->lt($today) => 'overdue',
                default => $deal->expected_close_on->format('Y-m'),
            };
            $buckets[$key][] = $deal;
        }

        $rows = [];
        foreach ($buckets as $key => $deals) {
            $deals = collect($deals);
            $label = match ($key) {
                'none' => 'No expected date', 'overdue' => 'Past the expected date',
                default => \Illuminate\Support\Carbon::createFromFormat('!Y-m', $key)->format('F Y'),
            };
            $rows[] = [
                'key' => $key, 'label' => $label, 'count' => $deals->count(), 'totals' => DealValue::byCurrency($deals->whereNotNull('amount_cents')),
                'weighted' => DealValue::weighted($deals), 'value' => DealValue::summarise($deals),
            ];
        }

        $rank = fn (string $key) => match ($key) { 'overdue' => '0', 'none' => '9', default => '1'.$key };
        usort($rows, fn ($a, $b) => strcmp($rank($a['key']), $rank($b['key'])));

        return $rows;
    }

    /** @return array<string,mixed> */
    private function results(Collection $closed): array
    {
        $won = $closed->where('status', 'won');
        $lost = $closed->where('status', 'lost');
        $decided = $won->count() + $lost->count();
        $days = $won->filter(fn (Deal $d) => $d->closed_at)->map(fn (Deal $d) => $d->created_at->diffInDays($d->closed_at, true));

        return [
            'won' => $won->count(), 'lost' => $lost->count(),
            'winRate' => $decided ? (int) round($won->count() / $decided * 100) : null,
            'wonTotals' => DealValue::byCurrency($won->whereNotNull('amount_cents')), 'lostTotals' => DealValue::byCurrency($lost->whereNotNull('amount_cents')),
            'wonValue' => DealValue::summarise($won), 'lostValue' => DealValue::summarise($lost),
            'avgDaysToWin' => $days->isNotEmpty() ? (int) round($days->avg()) : null,
        ];
    }

    /** Open deals nobody has touched for STALLED_DAYS: no stage change, edit or activity. */
    private function stalled(Collection $open): Collection
    {
        $cutoff = now()->subDays(self::STALLED_DAYS);

        return $open->map(function (Deal $d) {
            $d->last_touch = collect([$d->updated_at, $d->activities_max_created_at ? \Illuminate\Support\Carbon::parse($d->activities_max_created_at) : null])->filter()->max();

            return $d;
        })->filter(fn (Deal $d) => $d->last_touch->lt($cutoff))->sortBy('last_touch')->take(10)->values();
    }

    /** Which lead sources turn into won deals. The source is the one recorded on the deal's contact. */
    private function bySource(\Illuminate\Support\Carbon $since, Collection $closed): array
    {
        $created = Deal::visible()->with('contact')->where('created_at', '>=', $since)->get();
        $sources = $created->merge($closed)->unique('id')->groupBy(fn (Deal $d) => $d->contact?->source ?? 'unknown');

        return $sources->map(function (Collection $deals, string $source) use ($created, $closed) {
            $wonDeals = $closed->where('status', 'won')->filter(fn (Deal $d) => ($d->contact?->source ?? 'unknown') === $source);
            $lostCount = $closed->where('status', 'lost')->filter(fn (Deal $d) => ($d->contact?->source ?? 'unknown') === $source)->count();
            $decided = $wonDeals->count() + $lostCount;

            return [
                'source' => $source,
                'created' => $created->filter(fn (Deal $d) => ($d->contact?->source ?? 'unknown') === $source)->count(),
                'won' => $wonDeals->count(), 'lost' => $lostCount,
                'winRate' => $decided ? (int) round($wonDeals->count() / $decided * 100) : null,
                'wonTotals' => DealValue::byCurrency($wonDeals->whereNotNull('amount_cents')), 'wonValue' => DealValue::summarise($wonDeals),
            ];
        })->sortByDesc('created')->values()->all();
    }

    private function byOwner(Collection $open, Collection $closed): array
    {
        $owners = $open->merge($closed)->groupBy(fn (Deal $d) => $d->owner?->name ?? 'Unassigned');

        return $owners->map(function (Collection $deals, string $name) use ($open, $closed) {
            $key = fn (Deal $d) => $d->owner?->name ?? 'Unassigned';
            $theirOpen = $open->filter(fn (Deal $d) => $key($d) === $name);
            $wonDeals = $closed->where('status', 'won')->filter(fn (Deal $d) => $key($d) === $name);

            return [
                'owner' => $name, 'open' => $theirOpen->count(), 'openTotals' => DealValue::byCurrency($theirOpen->whereNotNull('amount_cents')), 'openValue' => DealValue::summarise($theirOpen),
                'won' => $wonDeals->count(), 'wonTotals' => DealValue::byCurrency($wonDeals->whereNotNull('amount_cents')), 'wonValue' => DealValue::summarise($wonDeals),
            ];
        })->sortByDesc('open')->values()->all();
    }
}
