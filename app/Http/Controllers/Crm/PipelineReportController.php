<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Queries\PipelineReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PipelineReportController extends Controller
{
    public const PERIODS = [30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last 12 months'];

    public function __invoke(Request $request, PipelineReport $report): View
    {
        $days = (int) $request->query('days', 90);
        $days = array_key_exists($days, self::PERIODS) ? $days : 90;

        return view('crm.report', ['report' => $report->build($days), 'periods' => self::PERIODS, 'stalledDays' => PipelineReport::STALLED_DAYS]);
    }
}
