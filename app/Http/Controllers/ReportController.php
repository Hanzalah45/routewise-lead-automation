<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Services\Engage\SlaMetrics;
use App\Support\SqlDialect;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    /** The Monday report: where enquiries went missing, with the leads to open and the people to ask. */
    public function leakage(Request $request, \App\Services\Engage\LeakageReport $report): View
    {
        $days = in_array((int) $request->query('days'), [7, 14, 30], true) ? (int) $request->query('days') : 7;

        return view('reports.leakage', ['r' => $report->build($days)]);
    }

    /** Which source brings leads that are worth chasing, and how fast each one gets answered. */
    public function sources(Request $request, SlaMetrics $metrics): View
    {
        $days = in_array((int) $request->query('days'), [7, 14, 30, 90], true) ? (int) $request->query('days') : 14;
        $since = now()->subDays($days - 1)->startOfDay();
        $skip = [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD];

        // One grouped query for every source's counts; the database does the adding, so a big workspace never loads its leads into memory.
        $in = "'".implode("','", $skip)."'";
        $junkIn = "'".Lead::STATUS_SPAM."','".Lead::STATUS_DUPLICATE."'";
        $totals = Lead::visible()->where('received_at', '>=', $since)->toBase()->groupBy('lead_source_id')->selectRaw(implode(', ', [
            'lead_source_id', 'COUNT(*) as received',
            SqlDialect::countIf("status NOT IN ({$in})").' as qualified',
            SqlDialect::countIf("tier = 'hot' AND status NOT IN ({$in})").' as hot',
            SqlDialect::countIf('fast_track = '.SqlDialect::true()).' as fast',
            SqlDialect::countIf(SqlDialect::jsonText('ai', 'intent')." = 'buying'").' as buying',
            SqlDialect::countIf("status = '".Lead::STATUS_SYNCED."'").' as synced',
            SqlDialect::countIf("status IN ({$junkIn})").' as junk',
            "AVG(CASE WHEN status NOT IN ({$in}) THEN score END) as avg_score",
        ]))->get()->keyBy('lead_source_id');

        // Deals finished in this period, counted per source. A deal's source is the one recorded on its contact (the same rule as the pipeline report).
        $finished = \App\Models\Deal::visible()->with('contact:id,source')->whereIn('status', ['won', 'lost'])->where('closed_at', '>=', $since)
            ->orderByDesc('id')->limit((int) config('hizflow.report_max_deals', 5000))->get(['id', 'contact_id', 'status'])
            ->groupBy(fn ($d) => $d->contact?->source ?? 'unknown')->map(fn ($g) => ['won' => $g->where('status', 'won')->count(), 'lost' => $g->where('status', 'lost')->count()]);

        $rows = LeadSource::orderBy('name')->get()->map(function (LeadSource $source) use ($since, $totals, $metrics, $finished) {
            $t = $totals->get($source->id);
            $received = (int) ($t->received ?? 0);
            $qualified = (int) ($t->qualified ?? 0);
            $sla = $received > 0 ? $metrics->summarise(Lead::visible()->where('lead_source_id', $source->id)->where('received_at', '>=', $since)) : ['median_seconds' => null, 'met_pct' => null];

            $deals = $finished->get($source->isWebhook() ? $source->slug : $source->kind, ['won' => 0, 'lost' => 0]);
            $decided = $deals['won'] + $deals['lost'];

            return [
                'won' => $deals['won'], 'lost' => $deals['lost'], 'win_rate' => $decided > 0 ? (int) round($deals['won'] / $decided * 100) : null,
                'name' => $source->name, 'received' => $received, 'qualified' => $qualified,
                'hot' => (int) ($t->hot ?? 0), 'fast' => (int) ($t->fast ?? 0), 'buying' => (int) ($t->buying ?? 0),
                'synced' => (int) ($t->synced ?? 0),
                'junk_pct' => $received > 0 ? (int) round($t->junk / $received * 100) : null,
                'avg_score' => $qualified === 0 ? null : (int) round($t->avg_score),
                'median' => $sla['median_seconds'], 'met_pct' => $sla['met_pct'],
            ];
        })->sortByDesc('hot')->values();

        return view('reports.sources', ['rows' => $rows, 'days' => $days, 'total' => $rows->sum('received')]);
    }
}
