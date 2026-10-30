<?php

namespace App\Queries;

use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use Illuminate\Support\Collection;

/**
 * The pipeline board: for each stage, its deals and totals. Open stages list every deal; won and lost stages list the most recent
 * ones so the board stays readable. Amounts are summed per currency, never converted, because Routewise has no exchange rates.
 */
class DealBoard
{
    private const CLOSED_LIMIT = 12;

    /** @return Collection<int,array{stage:PipelineStage,deals:Collection,count:int,totals:array<string,int>,weighted:array<string,int>}> */
    public function columns(Pipeline $pipeline, ?string $ownerFilter = null): Collection
    {
        return $pipeline->stages->map(function (PipelineStage $stage) use ($ownerFilter) {
            $base = Deal::visible()->where('stage_id', $stage->id);
            if ($ownerFilter) {
                $ownerFilter === 'none' ? $base->whereNull('owner_id') : $base->where('owner_id', $ownerFilter);
            }

            $all = (clone $base)->get(['amount_cents', 'currency', 'amount_status']);
            $deals = (clone $base)->with(['contact', 'company', 'owner'])->orderByDesc($stage->isClosed() ? 'closed_at' : 'updated_at')
                ->when($stage->isClosed(), fn ($q) => $q->limit(self::CLOSED_LIMIT))->get();

            $totals = $all->whereNotNull('amount_cents')->groupBy('currency')->map(fn ($g) => (int) $g->sum('amount_cents'))->all();

            return [
                'stage' => $stage,
                'deals' => $deals,
                'count' => $all->count(),
                'totals' => $totals,
                'unvalued' => $all->whereNull('amount_cents')->count(),
                'weighted' => $stage->kind === 'open' ? array_map(fn ($cents) => intdiv($cents * (int) $stage->probability + 50, 100), $totals) : [],
            ];
        });
    }
}
