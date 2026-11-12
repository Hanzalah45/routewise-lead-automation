<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\Owner;
use App\Services\Leads\LeadRouter;
use App\Support\Countries;
use App\Support\WorkspaceTime;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Who gets the next lead, and why": the rules in plain words, and a try-it that asks the real router (nothing is saved or sent).
 * Everyone can read it; the people who change the answer are named on the page.
 */
class AssignmentController extends Controller
{
    public function show(Request $request, LeadRouter $router, WorkspaceTime $time): View
    {
        $countries = Countries::all();
        $country = strtoupper(trim((string) $request->query('country', '')));
        $country = array_key_exists($country, $countries) ? $country : '';
        $kind = $request->query('kind') === 'large' ? 'large' : 'small';
        $tried = $request->query->has('kind') || $request->query->has('country');

        // An unsaved lead with only what routing looks at: the country and how big the customer looks.
        $probe = (new Lead)->forceFill(['country' => $country ?: null, 'tier' => $kind === 'large' ? 'hot' : 'cold']);
        $choice = $router->choose($probe);
        $segment = $router->segment($probe);
        $chosenId = $tried ? $choice['owner']?->id : null;   // before anyone tries, the list shows availability only, not a made-up winner

        $load = Lead::whereNotNull('owner_id')->where('routed_at', '>=', $time->startOfToday())->selectRaw('owner_id, count(*) as total')->groupBy('owner_id')->pluck('total', 'owner_id');
        $rows = Owner::orderBy('name')->orderBy('id')->get()->map(function (Owner $o) use ($country, $segment, $load, $chosenId, $time, $countries, $tried, $choice) {
            $today = (int) ($load[$o->id] ?? 0);
            $regions = $o->regionList();
            $segments = $o->segmentList();
            [$state, $note] = match (true) {
                $o->id === $chosenId => ['next', 'Gets the next lead'.(str_contains($choice['reason'], 'backup owner') ? ' (as the backup owner)' : '')],
                ! $o->active => ['out', 'Paused: gets no new leads'],
                $o->isAway() => ['out', 'Away until '.$time->show($o->away_until, 'j M, H:i')],
                $today >= $o->capacity_per_day => ['out', "Full today ({$today} of {$o->capacity_per_day})"],
                $country !== '' && $regions !== [] && ! in_array($country, $regions, true) => ['other', 'Does not cover '.($countries[$country] ?? $country)],
                $tried && $segments !== [] && ! in_array($segment, $segments, true) => ['other', 'Handles '.implode(' and ', array_map(fn ($s) => $s === 'smb' ? 'small and mid-size' : 'large', $segments)).' customers only'],
                default => ['ready', $tried ? 'Could take it, but someone else is ahead (fewer leads today, or added first)' : 'Available'],
            };

            return [
                'owner' => $o, 'state' => $state, 'note' => $note, 'today' => $today,
                'covers' => $regions === [] ? 'Anywhere' : implode(', ', array_map(fn ($c) => $countries[$c] ?? $c, $regions)),
                'handles' => $segments === [] ? 'Any customer' : implode(' and ', array_map(fn ($s) => $s === 'smb' ? 'small and mid-size' : 'large', $segments)),
            ];
        });

        return view('assignment.show', [
            'countries' => $countries, 'country' => $country, 'kind' => $kind, 'tried' => $tried,
            'choice' => $choice, 'rows' => $rows, 'catchAll' => $router->catchAll(),
            'canChange' => (bool) auth()->user()?->can('manage'),
        ]);
    }
}
