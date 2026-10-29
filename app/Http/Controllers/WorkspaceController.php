<?php

namespace App\Http\Controllers;

use App\Actions\Workspaces\RemoveSampleData;
use App\Actions\Workspaces\SwitchWorkspace;
use App\Actions\Workspaces\UpdateWorkspace;
use App\Http\Requests\Workspaces\UpdateWorkspaceRequest;
use App\Models\Workspace;
use App\Services\Onboarding\SampleData;
use App\Support\Countries;
use App\Support\CurrentWorkspace;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function edit(CurrentWorkspace $current, SampleData $sample): View
    {
        return view('workspace.settings', [
            'workspace' => $current->require(),
            'countries' => Countries::all(),
            'timezones' => DateTimeZone::listIdentifiers(),
            'hasSample' => $sample->exists(),
        ]);
    }

    public function update(UpdateWorkspaceRequest $request, CurrentWorkspace $current, UpdateWorkspace $update): RedirectResponse
    {
        $update->handle($current->require(), $request->user(), $request->validated());

        return redirect()->route('workspace.edit')->with('status', 'Workspace settings saved.');
    }

    public function switch(Request $request, Workspace $workspace, SwitchWorkspace $switch): RedirectResponse
    {
        $switch->handle($request->user(), $workspace);

        return redirect()->route('dashboard')->with('status', "Now working in {$workspace->name}.");
    }

    public function removeSampleData(Request $request, RemoveSampleData $remove): RedirectResponse
    {
        $count = $remove->handle($request->user());

        return back()->with('status', "Removed {$count} sample lead".($count === 1 ? '' : 's').'. Your real leads were not touched.');
    }
}
