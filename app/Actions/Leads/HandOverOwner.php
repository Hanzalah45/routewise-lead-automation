<?php

namespace App\Actions\Leads;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\Owner;
use App\Models\User;

/**
 * Moves every lead an owner profile holds (and its open follow-ups and meetings) to another active owner, or to nobody. Used when someone leaves
 * or an owner is paused, so their leads are not left waiting on a person who will not answer. Each lead keeps its own history line through
 * ReassignLead. A run moves at most 1000 leads; run it again for more.
 */
class HandOverOwner
{
    public const BATCH = 1000;

    public function __construct(private readonly ReassignLead $reassign) {}

    /** @return int how many leads were moved */
    public function handle(Owner $from, ?Owner $to, User $actor): int
    {
        if ($to && $to->id === $from->id) {
            throw RuleViolation::because(__('Choose a different owner.'));
        }
        if ($to && ! $to->active) {
            throw RuleViolation::because(__('That owner is paused and does not receive leads. Choose an active owner.'));
        }

        $moved = 0;
        Lead::where('owner_id', $from->id)->whereNull('closed_at')->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE])->orderBy('id')->limit(self::BATCH)->get()->each(function (Lead $lead) use ($to, $actor, $from, &$moved) {
            $this->reassign->handle($lead, $to, $actor, 'Handover from '.$from->name);
            $moved++;
        });
        Meeting::where('owner_id', $from->id)->where('status', 'scheduled')->update(['owner_id' => $to?->id]);
        AuditLog::record('owner.handed_over', $actor, $from, ['to' => $to?->name, 'leads' => $moved]);

        return $moved;
    }
}
