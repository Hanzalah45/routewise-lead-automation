<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Http\Api\PresentExtras;
use App\Http\Controllers\TeamController;
use App\Models\Owner;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Teams and who is in them (admins and owners), by the screen's own rules. */
class TeamsController extends ExtrasController
{
    public function index(Request $request): JsonResponse
    {
        return $this->page($request, Team::with(['owners' => fn ($q) => $q->orderBy('name')])->orderBy('name'), [PresentExtras::class, 'team']);
    }

    public function store(Request $request, TeamController $screen): JsonResponse
    {
        $this->screen(fn () => $screen->store($request));

        return $this->created(PresentExtras::team(Team::where('name', trim($request->input('name')))->firstOrFail()));
    }

    public function update(Request $request, Team $team, TeamController $screen): JsonResponse
    {
        $this->screen(fn () => $screen->update($request, $team));

        return $this->one(PresentExtras::team($team->refresh()));
    }

    public function destroy(Request $request, Team $team, TeamController $screen): JsonResponse
    {
        return $this->done($this->screen(fn () => $screen->destroy($request, $team)));
    }

    /** "team" is a team id, or null to take the owner out of their team. */
    public function assign(Request $request, Owner $owner, TeamController $screen): JsonResponse
    {
        $request->validate(['team' => ['present', 'nullable', 'string', 'max:36']]);

        return $this->done($this->screen(fn () => $screen->assign($request, $owner)));
    }
}
