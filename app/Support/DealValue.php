<?php

namespace App\Support;

use App\Models\Deal;
use Illuminate\Support\Collection;

/**
 * Totals over a set of deals, with the three kinds of amount kept apart:
 *  confirmed: a person marked the figure as confirmed
 *  estimated: a figure that is still an estimate (including amounts recorded before status was tracked)
 *  not set:   no amount; counted, never summed, never treated as zero
 * Everything is whole minor units per currency, and nothing is converted between currencies. No floating point is used.
 */
final class DealValue
{
    /**
     * @param  Collection<int,Deal>  $deals
     * @return array{confirmed:array<string,int>,estimated:array<string,int>,total:array<string,int>,valued:int,unvalued:int,count:int}
     */
    public static function summarise(Collection $deals): array
    {
        $valued = $deals->whereNotNull('amount_cents');

        return [
            'confirmed' => self::byCurrency($valued->where('amount_status', 'confirmed')),
            'estimated' => self::byCurrency($valued->filter(fn (Deal $d) => $d->amount_status !== 'confirmed')),
            'total' => self::byCurrency($valued),
            'valued' => $valued->count(),
            'unvalued' => $deals->count() - $valued->count(),
            'count' => $deals->count(),
        ];
    }

    /** @return array<string,int> */
    public static function byCurrency(Collection $deals): array
    {
        return $deals->groupBy('currency')->map(fn (Collection $g) => (int) $g->sum('amount_cents'))->all();
    }

    /**
     * Amount times the stage's win probability (0 to 100), per currency. The products are summed exactly and rounded once to the cent.
     *
     * @param  Collection<int,Deal>  $deals  deals with their stage loaded
     * @return array<string,int>
     */
    public static function weighted(Collection $deals): array
    {
        return $deals->whereNotNull('amount_cents')->groupBy('currency')
            ->map(fn (Collection $g) => intdiv((int) $g->sum(fn (Deal $d) => $d->amount_cents * (int) ($d->stage->probability ?? 0)) + 50, 100))
            ->all();
    }
}
