<?php

namespace App\Http\Controllers;

use App\Models\Owner;
use App\Queries\DealBoard;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The pipeline as one calm board: a column per stage, a card per deal. Same data, same visibility rules and the same move action as the
 * classic deals board; only the screen is new.
 */
class PipelineFocusController extends Controller
{
    public function __invoke(Request $request, PipelineProvisioner $pipelines, DealBoard $board): View
    {
        $pipeline = $pipelines->ensureDefault();
        $columns = $board->columns($pipeline, $request->query('owner'));

        // The money still to be won: open stages only, summed per currency (Routewise never converts currencies).
        $open = [];
        foreach ($columns->filter(fn ($c) => $c['stage']->kind === 'open') as $col) {
            foreach ($col['totals'] as $currency => $cents) {
                $open[$currency] = ($open[$currency] ?? 0) + $cents;
            }
        }

        return view('pipeline-focus', [
            'pipeline' => $pipeline,
            'columns' => $columns,
            'owners' => Owner::orderBy('name')->get(),
            'openTotals' => $open,
            'canAct' => $request->user()->canAct(),
        ]);
    }
}
