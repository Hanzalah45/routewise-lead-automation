<?php

namespace App\Http\Controllers;

use App\Queries\CallReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Call activity per owner, for people who may review calls. */
class CallReportController extends Controller
{
    public function __invoke(Request $request, CallReport $report): View
    {
        $days = in_array((int) $request->query('days'), [7, 14, 30, 90], true) ? (int) $request->query('days') : 30;

        return view('reports.calls', ['days' => $days] + $report->forDays($days));
    }
}
