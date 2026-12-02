<?php

namespace App\Http\Controllers;

use App\Models\Owner;
use App\Services\Dashboard\AgentMetrics;
use App\Services\Dashboard\TeamMetrics;
use App\Services\DashboardMetrics;
use App\Support\CurrentWorkspace;
use App\Support\RecordVisibility;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One address, the right dashboard for the person:
 *  - a member who has a lead owner profile lands on their own figures ("My work");
 *  - everyone else lands on the overview, which adds the team's figures for people who may read every lead.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardMetrics $metrics, TeamMetrics $team, AgentMetrics $agent, RecordVisibility $visibility, CurrentWorkspace $current): View
    {
        $data = $request->validate(['view' => ['nullable', 'in:overview,mine'], 'agent' => ['nullable', 'integer']]);
        $user = $request->user();
        $mineId = $visibility->ownerId($user);
        $limited = $visibility->restricted($user);

        // Looking at somebody else's figures is for people who may read every lead anyway.
        $asked = isset($data['agent']) ? (int) $data['agent'] : null;
        abort_if($asked !== null && $asked !== $mineId && $limited, 404);

        $role = $user->roleIn($current->get());
        $view = $asked !== null ? 'mine' : ($data['view'] ?? ($role === 'member' && $mineId ? 'mine' : 'overview'));

        if ($view === 'mine') {
            $id = $asked ?? $mineId;
            if ($id !== null) {
                return view('dashboard-agent', $agent->build(Owner::findOrFail($id)) + ['mineId' => $mineId]);
            }
        }

        return view('dashboard', $metrics->build() + ['team' => $limited ? null : $team->build(), 'mineId' => $mineId]);
    }
}
