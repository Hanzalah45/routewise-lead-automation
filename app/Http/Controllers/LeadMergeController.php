<?php

namespace App\Http\Controllers;

use App\Actions\Leads\MergeDuplicate;
use App\Actions\Leads\MergeLeads;
use App\Actions\Leads\UndoLeadMerge;
use App\Exceptions\RuleViolation;
use App\Models\Lead;
use App\Models\LeadMerge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Merging linked duplicates into the earlier lead: one at a time from the duplicate, or all of a lead's duplicates at once from the earlier lead. */
class LeadMergeController extends Controller
{
    /** Merges this duplicate into the lead it is linked to. */
    public function store(Request $request, Lead $lead, MergeDuplicate $merge): RedirectResponse
    {
        $into = $merge->handle($lead, $request->user());

        return redirect()->route('leads.focus', $into->uuid)->with('status', __('Merged. Everything from the second enquiry is now on this lead.'));
    }

    /** Merges any other lead a person picked into this one. This lead stays; the picked lead's history moves here and its row is removed. */
    public function another(Request $request, Lead $lead, MergeLeads $merge): RedirectResponse
    {
        $uuid = $request->input('other');
        $other = is_string($uuid) && $uuid !== '' ? Lead::visible()->where('uuid', $uuid)->first() : null;
        if (! $other) {
            return back()->with('error', __('Pick the lead to merge into this one: type at least 2 letters of a name, email or phone and choose from the list.'));
        }
        $name = $other->fullName();
        $into = $merge->handle($other, $lead, $request->user(), 'manual');

        return redirect()->route('leads.focus', $into->uuid)->with('status', __('Merged. :name is now part of this lead. You can undo this for :days days.', ['name' => $name, 'days' => LeadMerge::DAYS]));
    }

    /** Undoes one merge: the removed lead comes back as its own lead. */
    public function undo(Request $request, Lead $lead, int $merge, UndoLeadMerge $undo): RedirectResponse
    {
        $record = LeadMerge::where('survivor_id', $lead->id)->findOrFail($merge);
        $back = $undo->handle($record, $request->user());

        return redirect()->route('leads.focus', $back->uuid)->with('status', __('Undone. :full_name is a separate lead again.', ['full_name' => $back->fullName()]));
    }

    /** Merges every linked duplicate of this lead into it. */
    public function all(Request $request, Lead $lead, MergeDuplicate $merge): RedirectResponse
    {
        $done = 0;
        $skipped = [];
        foreach (Lead::visible()->where('duplicate_of_id', $lead->id)->where('status', Lead::STATUS_DUPLICATE)->orderBy('id')->get() as $dup) {
            try {
                $merge->handle($dup, $request->user());
                $done++;
            } catch (RuleViolation $e) {
                $skipped[] = $e->getMessage();
            }
        }
        if ($done === 0) {
            return back()->with('error', $skipped[0] ?? 'This lead has no linked duplicates to merge.');
        }

        return back()->with('status', trans_choice('{1} Merged :count duplicate enquiry into this lead.|[0,*] Merged :count duplicate enquiries into this lead.', $done, ['count' => $done]).($skipped ? ' '.__(':count could not be merged.', ['count' => count($skipped)]) : ''));
    }
}
