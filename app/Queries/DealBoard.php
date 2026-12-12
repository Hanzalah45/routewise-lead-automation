<?php

namespace App\Queries;

use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use Illuminate\Support\Collection;

/**
 * The pipeline board: for each stage, its deals and totals. Open stages list every deal; won and lost stages list the most recent
 * ones so the board stays readable. Amounts are summed per currency, never converted, because HizFlow has no exchange rates.
 */
class DealBoard
{
    private const CLOSED_LIMIT = 12;
    public const PAGE = 20;      // cards a column shows to start with, and how many "Show more" adds
    public const MAX = 100;      // most cards one column ever shows; past that the owner filter narrows it

    /**
     * Counts and money come from the database (count and sum per currency), never from the cards that happen to be on the page,
     * so a column of 5,000 deals still shows the right total while loading only its first cards.
     *
     * @param  array<int,int>  $limits  stage id => how many cards to show
     * @return Collection<int,array{stage:PipelineStage,deals:Collection,count:int,shown:int,totals:array<string,int>,weighted:array<string,int>}>
     */
    public function columns(Pipeline $pipeline, ?string $ownerFilter = null, array $limits = []): Collection
    {
        return $pipeline->stages->map(function (PipelineStage $stage) use ($ownerFilter, $limits) {
            $base = Deal::visible()->where('stage_id', $stage->id);
            if ($ownerFilter) {
                $ownerFilter === 'none' ? $base->whereNull('owner_id') : (ctype_digit((string) $ownerFilter) ? $base->where('owner_id', $ownerFilter) : $base->whereRaw('1 = 0'));
            }

            $count = (clone $base)->count();
            $unvalued = (clone $base)->whereNull('amount_cents')->count();
            $totals = (clone $base)->whereNotNull('amount_cents')->selectRaw('currency, sum(amount_cents) as total')->groupBy('currency')->orderByDesc('total')
                ->pluck('total', 'currency')->map(fn ($t) => (int) $t)->all();

            $first = $stage->isClosed() ? self::CLOSED_LIMIT : self::PAGE;   // won and lost columns open on the latest few, and can be widened like any other
            $limit = max($first, min(self::MAX, (int) ($limits[$stage->id] ?? $first)));
            $deals = (clone $base)->with(['contact', 'company', 'owner'])->orderByDesc($stage->isClosed() ? 'closed_at' : 'updated_at')->orderByDesc('id')->limit($limit)->get();

            return [
                'stage' => $stage,
                'deals' => $deals,
                'count' => $count,
                'shown' => $deals->count(),
                'limit' => $limit,
                'totals' => $totals,
                'unvalued' => $unvalued,
                'weighted' => $stage->kind === 'open' ? array_map(fn ($cents) => intdiv($cents * (int) $stage->probability + 50, 100), $totals) : [],
            ];
        });
    }
}
