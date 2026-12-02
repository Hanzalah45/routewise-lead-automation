<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Api\Present;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Crm\PipelineReportController;
use App\Http\Controllers\ReportController;
use App\Models\Deal;
use App\Queries\CallReport;
use App\Queries\PipelineReport;
use App\Services\DashboardMetrics;
use App\Services\Engage\SlaMetrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The numbers behind the report screens, from the same queries. Money is in minor units (cents) per currency. */
class ReportsController extends ApiController
{
    public function dashboard(DashboardMetrics $metrics): JsonResponse
    {
        $m = $metrics->build();

        return $this->one([
            'days' => DashboardMetrics::DAYS,
            'kpis' => ['attention' => (int) $m['kpis']['attention']] + $m['kpis'],
            'funnel' => $m['funnel'],
            'tiers' => $m['tiers'],
            'attention' => $m['attentionBreakdown'],
            'response_times' => $m['sla'],
            'per_day' => array_map(fn (array $d) => ['date' => $d['date']->format('Y-m-d')] + $d, $m['series']),
            'sources' => $m['sources'],
            'crm_calls_24h' => $m['attempts'],
        ]);
    }

    public function sources(Request $request, SlaMetrics $metrics, ReportController $web): JsonResponse
    {
        $request->validate(['days' => ['nullable', Rule::in([7, 14, 30, 90])]]);
        $data = $web->sources($request, $metrics)->getData();   // the screen's own figures, without drawing the page

        return $this->one(['days' => $data['days'], 'total' => $data['total'], 'rows' => $data['rows']->values()->all()]);
    }

    public function pipeline(Request $request, PipelineReport $report): JsonResponse
    {
        $data = $request->validate(['days' => ['nullable', Rule::in(array_keys(PipelineReportController::PERIODS))]]);
        $r = $report->build((int) ($data['days'] ?? 90));
        $r['stalled'] = $r['stalled']->map(fn (Deal $d) => [
            'id' => $d->uuid, 'name' => $d->name, 'stage' => $d->stage->name, 'owner' => $d->owner?->name, 'last_touched_at' => Present::time($d->last_touch),
        ])->values()->all();

        return $this->one($r);
    }

    public function calls(Request $request, CallReport $report): JsonResponse
    {
        $data = $request->validate(['days' => ['nullable', Rule::in([7, 14, 30, 90])]]);
        $days = (int) ($data['days'] ?? 30);
        $r = $report->forDays($days);

        return $this->one(['days' => $days, 'totals' => $r['totals'], 'rows' => $r['rows']->all()]);
    }
}
