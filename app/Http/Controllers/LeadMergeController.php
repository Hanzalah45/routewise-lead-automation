<?php

namespace App\Http\Controllers;

use App\Actions\Leads\MergeDuplicate;
use App\Exceptions\RuleViolation;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Merging linked duplicates into the earlier lead: one at a time from the duplicate, or all of a lead's duplicates at once from the earlier lead. */
class LeadMergeController extends Controller
{
    /** Merges this duplicate into the lead it is linked to. */
    public function store(Request $request, Lead $lead, MergeDuplicate $merge): RedirectResponse
    {
        $into = $merge->handle($lead, $request->user());

        return redirect()->route('leads.focus', $into->uuid)->with('status', 'Merged. Everything from the second enquiry is now on this lead.');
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

        return back()->with('status', "Merged {$done} duplicate ".($done === 1 ? 'enquiry' : 'enquiries').' into this lead.'.($skipped ? ' '.count($skipped).' could not be merged.' : ''));
    }
}
