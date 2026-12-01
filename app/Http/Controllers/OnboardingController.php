<?php

namespace App\Http\Controllers;

use App\Http\Requests\Workspaces\StoreWorkspaceRequest;
use App\Services\Onboarding\WorkspaceFactory;
use App\Support\Countries;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Creates a workspace (the first one after signup, or an additional one) and starts its free trial. */
class OnboardingController extends Controller
{
    public function create(Request $request): View
    {
        return view('onboarding.create', [
            'countries' => Countries::all(),
            'timezones' => DateTimeZone::listIdentifiers(),
            'first' => ! $request->user()->memberships()->where('status', 'active')->exists(),
            'trialDays' => (int) config('routewise.trial_days'),
        ]);
    }

    public function store(StoreWorkspaceRequest $request, WorkspaceFactory $factory): RedirectResponse
    {
        $workspace = $factory->create($request->user(), $request->workspaceAttributes(), $request->wantsSampleData());

        return redirect()->route('today')->with('status', __(':name is ready. Your free trial runs for :days days.', ['name' => $workspace->name, 'days' => config('routewise.trial_days')]));
    }
}
