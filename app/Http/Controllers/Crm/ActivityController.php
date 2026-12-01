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

        return back()->with('status', __('Added.'));
    }

    public function forDeal(ActivityRequest $request, Deal $deal, AddActivity $add): RedirectResponse
    {
        $add->handle($deal, $request->user(), $request->validated());

        return back()->with('status', __('Added.'));
    }

    public function toggle(Activity $activity, ToggleTask $toggle): RedirectResponse
    {
        // A task belongs to a contact or a deal; a member who may not read either may not complete it.
        $readable = ($activity->deal_id && Deal::visible()->whereKey($activity->deal_id)->exists())
            || ($activity->contact_id && Contact::visible()->whereKey($activity->contact_id)->exists())
            || (! $activity->deal_id && ! $activity->contact_id && ! app(\App\Support\RecordVisibility::class)->restricted());
        abort_unless($readable, 404);

        $task = $toggle->handle($activity);

        return back()->with('status', $task->completed_at ? __('Task completed.') : __('Task reopened.'));
    }
}
