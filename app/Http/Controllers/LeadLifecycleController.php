<?php

namespace App\Http\Controllers;

use App\Actions\FollowUps\PlanChase;
use App\Actions\Leads\CloseLead;
use App\Actions\Leads\ReopenLead;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What happens to a lead after first contact: plan a chase, or close it with a reason (and reopen it). HTTP only. */
class LeadLifecycleController extends Controller
{
    public function chase(Request $request, Lead $lead, PlanChase $plan): RedirectResponse
    {
        $data = $request->validate([
            'preset' => ['required', Rule::in(array_keys(PlanChase::PRESETS))],
            'kind' => ['required', Rule::in(array_keys(PlanChase::KINDS))],
        ], ['preset.required' => __('Choose when to follow up.'), 'kind.required' => __('Choose how to follow up.'), 'preset.in' => __('Choose when to follow up.'), 'kind.in' => __('Choose how to follow up.')]);

        $made = $plan->handle($lead, $data['preset'], $data['kind'], $request->user());

        return back()->with('status', count($made) === 1 ? __('Follow-up planned for tomorrow.') : __(':count follow-up reminders planned. They stop by themselves if the customer replies.', ['count' => count($made)]));
    }

    public function close(Request $request, Lead $lead, CloseLead $close): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(Lead::CLOSE_REASONS))],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['reason.required' => __('Choose why you are closing this lead.'), 'reason.in' => __('Choose why you are closing this lead.'), 'note.max' => __('The note can be at most 300 characters.')]);

        $lead = $close->handle($lead, $data['reason'], $data['note'] ?? null, $request->user());

        return back()->with('status', __('Lead closed: :closed_reason. You can reopen it any time.', ['closed_reason' => Lead::CLOSE_REASONS[$lead->closed_reason]]));
    }

    public function reopen(Request $request, Lead $lead, ReopenLead $reopen): RedirectResponse
    {
        $reopen->handle($lead, $request->user());

        return back()->with('status', __('Lead reopened. Plan what happens next.'));
    }
}
