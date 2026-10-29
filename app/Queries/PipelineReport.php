<?php

namespace App\Queries;

use App\Models\Deal;
use Illuminate\Support\Collection;

/**
 * Numbers about the sales pipeline, computed from this workspace's deals only. Amounts are summed per currency and never converted.
 * The weighted forecast is amount times the stage's win probability, and those probabilities are the workspace's own settings:
 * it is a way to read the pipeline, not a prediction, and with few deals it says little. The report shows deal counts beside every figure.
 */
class PipelineReport
{
    public const STALLED_DAYS = 14;

    /** @return array<string,mixed> */
    public function build(int $days): array
    {
        $since = now()->subDays($days);
        $open = Deal::with(['stage', 'owner'])->withMax('activities', 'created_at')->where('status', 'open')->get();
        $closed = Deal::with(['contact', 'owner'])->whereIn('status', ['won', 'lost'])->where('closed_at', '>=', $since)->get();

        return [
            'days' => $days,
            'open' => $this->openSummary($open),
            'forecast' => $this->forecast($open),
            'results' => $this->results($closed),
            'stalled' => $this->stalled($open),
            'bySource' => $this->bySource($since, $closed),
            'byOwner' => $this->byOwner($open, $closed),
        ];
    }

    /** @return array{count:int,totals:array<string,int>,weighted:array<string,int>,stages:list<array>} */
    private function openSummary(Collection $open): array
    {
        $stages = $open->groupBy('stage_id')->map(fn (Collection $deals) => [
            'name' => $deals->first()->stage->name, 'position' => $deals->first()->stage->position, 'probability' => $deals->first()->stage->probability,
            'count' => $deals->count(), 'totals' => $this->sum($deals),
        ])->sortBy('position')->values()->all();

        return ['count' => $open->count(), 'totals' => $this->sum($open), 'weighted' => $this->weighted($open), 'stages' => $stages];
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
            $rows[] = ['key' => $key, 'label' => $label, 'count' => $deals->count(), 'totals' => $this->sum($deals), 'weighted' => $this->weighted($deals)];
        }

        $rank = fn (string $key) => match ($key) { 'overdue' => '0', 'none' => '9', default => '1'.$key };
        usort($rows, fn ($a, $b) => strcmp($rank($a['key']), $rank($b['key'])));

        return $rows;
    }

    /** @return array{won:int,lost:int,winRate:?int,wonTotals:array<string,int>,lostTotals:array<string,int>,avgDaysToWin:?int} */
    private function results(Collection $closed): array
    {
        $won = $closed->where('status', 'won');
        $lost = $closed->where('status', 'lost');
        $decided = $won->count() + $lost->count();
        $days = $won->filter(fn (Deal $d) => $d->closed_at)->map(fn (Deal $d) => $d->created_at->diffInDays($d->closed_at, true));

        return [
            'won' => $won->count(), 'lost' => $lost->count(),
            'winRate' => $decided ? (int) round($won->count() / $decided * 100) : null,
            'wonTotals' => $this->sum($won), 'lostTotals' => $this->sum($lost),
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
        $created = Deal::with('contact')->where('created_at', '>=', $since)->get();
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
                'wonTotals' => $this->sum($wonDeals),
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

            return ['owner' => $name, 'open' => $theirOpen->count(), 'openTotals' => $this->sum($theirOpen), 'won' => $wonDeals->count(), 'wonTotals' => $this->sum($wonDeals)];
        })->sortByDesc('open')->values()->all();
    }

    /** @return array<string,int> cents per currency */
    private function sum(Collection $deals): array
    {
        return $deals->whereNotNull('amount_cents')->groupBy('currency')->map(fn (Collection $g) => (int) $g->sum('amount_cents'))->all();
    }

    /** @return array<string,int> */
    private function weighted(Collection $deals): array
    {
        return $deals->whereNotNull('amount_cents')->groupBy('currency')->map(fn (Collection $g) => (int) round($g->sum(fn (Deal $d) => $d->amount_cents * ($d->stage->probability ?? 0) / 100)))->all();
    }
}
