<?php

namespace App\Http\Controllers\Crm;

use App\Actions\Crm\AddActivity;
use App\Actions\Crm\ToggleTask;
use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\ActivityRequest;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Deal;
use Illuminate\Http\RedirectResponse;

class ActivityController extends Controller
{
    public function forContact(ActivityRequest $request, Contact $contact, AddActivity $add): RedirectResponse
    {
        $add->handle($contact, $request->user(), $request->validated());

        return back()->with('status', 'Added.');
    }

    public function forDeal(ActivityRequest $request, Deal $deal, AddActivity $add): RedirectResponse
    {
        $add->handle($deal, $request->user(), $request->validated());

        return back()->with('status', 'Added.');
    }

    public function toggle(Activity $activity, ToggleTask $toggle): RedirectResponse
    {
        $task = $toggle->handle($activity);

        return back()->with('status', $task->completed_at ? 'Task completed.' : 'Task reopened.');
    }
}
