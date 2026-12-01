<?php

namespace App\Actions\Leads;

use App\Exceptions\RuleViolation;
use App\Models\Lead;
use App\Models\User;

/**
 * Merges a later enquiry from the same person (a lead that intake linked as a duplicate) into the earlier lead, so there is one lead and one history.
 * The work is done by MergeLeads, which also keeps what is needed to undo the merge for 30 days. This class only decides whether a linked duplicate may be merged.
 */
class MergeDuplicate
{
    public function __construct(private readonly MergeLeads $merge) {}

    /** @throws RuleViolation when the lead is not a duplicate that can be merged */
    public function handle(Lead $duplicate, User $actor): Lead
    {
        if ($duplicate->status !== Lead::STATUS_DUPLICATE || ! $duplicate->duplicate_of_id) {
            throw RuleViolation::because(__('This lead is not a linked duplicate, so there is nothing to merge.'));
        }
        $original = Lead::visible()->find($duplicate->duplicate_of_id);
        if (! $original || $original->id === $duplicate->id) {
            throw RuleViolation::because(__('The earlier lead this one was linked to is not available to you, so it cannot be merged.'));
        }
        if ($original->status === Lead::STATUS_DUPLICATE || $original->status === Lead::STATUS_SPAM) {
            throw RuleViolation::because(__('The earlier lead is itself a duplicate or marked as spam. Merge it first, or mark this one as spam instead.'));
        }
        if ($original->erased_at !== null || $duplicate->erased_at !== null) {
            throw RuleViolation::because(__('Personal data was erased for this person, so these leads cannot be merged.'));
        }

        return $this->merge->handle($duplicate, $original, $actor, 'duplicate');
    }
}
