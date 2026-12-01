<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Owner;
use App\Models\Team;
use App\Support\RecordVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Teams for the "members see their team's leads" setting. Admins and owners only (route-level "manage" gate). */
class TeamController extends Controller
{
    public const MAX_TEAMS = 50;

    public function index(): View
    {
        return view('teams.index', ['teams' => Team::withCount('owners')->orderBy('name')->get(), 'owners' => \App\Support\Paging::guard(Owner::with('team')->orderBy('name')->orderBy('id')->paginate(\App\Support\Paging::size())->withQueryString()), 'scope' => app(RecordVisibility::class)->memberScope()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $name = $this->name($request);
        if (Team::count() >= self::MAX_TEAMS) {
            return back()->with('error', __('A workspace can have at most :max_teams teams.', ['max_teams' => self::MAX_TEAMS]));
        }
        $team = Team::create(['name' => $name]);
        AuditLog::record('team.created', $request->user(), $team, ['name' => $name]);

        return back()->with('status', __('Team ":name" created.', ['name' => $name]));
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        try {
            $name = $this->name($request, $team);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // The problem belongs to the row that was renamed, so it is said as a message, not under the add-team box.
            return back()->with('error', __('Team ":name" was not renamed. :first', ['name' => $team->name, 'first' => $e->validator->errors()->first()]));
        }
        $team->update(['name' => $name]);
        AuditLog::record('team.renamed', $request->user(), $team, ['name' => $name]);

        return back()->with('status', __('Team renamed.'));
    }

    public function destroy(Request $request, Team $team): RedirectResponse
    {
        $members = $team->owners()->count();
        AuditLog::record('team.deleted', $request->user(), $team, ['name' => $team->name, 'owners' => $members]);
        $team->delete();
        app(RecordVisibility::class)->flush();

        return back()->with('status', trans_choice('{1} Team deleted. :count lead owner is now in no team.|[0,*] Team deleted. :count lead owners are now in no team.', $members, ['count' => $members]));
    }

    public function assign(Request $request, Owner $owner): RedirectResponse
    {
        $uuid = (string) $request->input('team', '');
        $team = $uuid === '' ? null : Team::where('uuid', $uuid)->first();
        if ($uuid !== '' && ! $team) {
            return back()->with('error', __('That team does not exist.'));
        }
        $owner->update(['team_id' => $team?->id]);
        app(RecordVisibility::class)->flush();
        AuditLog::record('team.assigned', $request->user(), $owner, ['team' => $team?->name]);

        return back()->with('status', $team ? __(':name is now in :name2.', ['name' => $owner->name, 'name2' => $team->name]) : __(':name is in no team.', ['name' => $owner->name]));
    }

    private function name(Request $request, ?Team $except = null): string
    {
        $name = trim((string) $request->validate(['name' => ['required', 'string', 'min:2', 'max:80']])['name']);
        if (Team::where('name', $name)->when($except, fn ($q) => $q->where('id', '!=', $except->id))->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'A team with this name already exists.']);
        }

        return $name;
    }
}
