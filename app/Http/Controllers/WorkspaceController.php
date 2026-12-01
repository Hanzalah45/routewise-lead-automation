<?php

namespace App\Http\Controllers;

use App\Actions\Workspaces\RemoveSampleData;
use App\Actions\Workspaces\SwitchWorkspace;
use App\Actions\Workspaces\UpdateAccessSettings;
use App\Actions\Workspaces\UpdateWorkspace;
use App\Http\Requests\Workspaces\UpdateAccessRequest;
use App\Http\Requests\Workspaces\UpdateWorkspaceRequest;
use App\Models\Workspace;
use App\Services\Onboarding\SampleData;
use App\Support\Countries;
use App\Support\CurrentWorkspace;
use App\Support\RecordVisibility;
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
            'memberScope' => app(RecordVisibility::class)->memberScope(),
            'memberReassign' => app(RecordVisibility::class)->memberMayReassign(),
        ]);
    }

    public function update(UpdateWorkspaceRequest $request, CurrentWorkspace $current, UpdateWorkspace $update): RedirectResponse
    {
        $update->handle($current->require(), $request->user(), $request->validated());

        return redirect()->route('workspace.edit')->with('status', __('Workspace settings saved.'));
    }

    /** What members may read and do with leads. */
    public function access(UpdateAccessRequest $request, CurrentWorkspace $current, UpdateAccessSettings $update): RedirectResponse
    {
        $update->handle($current->require(), $request->user(), $request->validated('member_scope'), $request->boolean('member_reassign'), $request->validated('export_min_role'), $request->validated('review_min_role'));

        return redirect()->route('workspace.edit')->with('status', __('Access settings saved.'));
    }
    public function switch(Request $request, Workspace $workspace, SwitchWorkspace $switch): RedirectResponse
    {
        $switch->handle($request->user(), $workspace);

        return redirect()->route('today')->with('status', __('Now working in :name.', ['name' => $workspace->name]));
    }

    public function removeSampleData(Request $request, RemoveSampleData $remove): RedirectResponse
    {
        $count = $remove->handle($request->user());

        return back()->with('status', trans_choice('{1} Removed :count sample lead. Your real leads were not touched.|[0,*] Removed :count sample leads. Your real leads were not touched.', $count, ['count' => $count]));
    }
}
