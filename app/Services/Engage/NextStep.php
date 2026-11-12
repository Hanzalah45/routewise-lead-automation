<?php

namespace App\Services\Engage;

use App\Models\Lead;
use App\Models\Owner;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceTime;

/**
 * The two answers a lead page owes its reader: why this person has the lead, and what happens next if nobody makes first contact.
 * Both are read from the same settings the escalation really follows, so the sentence cannot promise something else.
 */
class NextStep
{
    public function __construct(private readonly AlertPlan $plan, private readonly EngageSettings $settings, private readonly WorkspaceTime $time) {}

    /** The routing note written when the lead was last given to someone (or to nobody), in the words it was recorded in. */
    public function why(Lead $lead): ?string
    {
        return $lead->events->whereIn('type', ['routed', 'unassigned', 'escalated', 'reassigned'])->last()?->message;
    }

    /** One sentence, or null when a person has already made first contact (or there is no clock). */
    public function next(Lead $lead): ?string
    {
        if ($lead->first_response_at !== null || $lead->sla_status === 'none' || $lead->isClosed()) {
            return null;
        }
        $holder = $lead->owner?->name;
        $stays = $holder ? "the lead stays with {$holder}" : 'the lead stays unassigned';
        $due = $lead->first_response_due_at ? $this->time->show($lead->first_response_due_at, 'j M, H:i') : null;
        [$userNames, $ownerNames] = $this->names();
        $reassign = $this->settings->reassignOnMiss();

        if ($lead->escalation_level >= 2) {
            return 'Both deadlines have passed. '.ucfirst($stays).' until somebody makes contact.';
        }
        if ($due === null) {
            return 'No deadline is running for this lead. Contact the lead to close it.';
        }
        if ($lead->escalation_level === 1) {
            return "If nobody makes contact by {$due}: ".$this->plan->summary('missed_second', $this->plan->get('missed_second'), $userNames, false, $ownerNames)." The timer then stops and {$stays}.";
        }

        // Routewise only TRIES to move it: there may be nobody free, in which case the lead stays where it is and the alerts still go out.
        $move = (! $holder || $reassign) ? 'Routewise tries to give the lead to the next best owner ('.($holder ? 'it stays with '.$holder.' if nobody is free' : 'it stays unassigned if nobody is free').'). ' : $stays.'. ';

        return "If nobody makes contact by {$due}, {$move}".$this->plan->summary('missed_first', $this->plan->get('missed_first'), $userNames, $reassign, $ownerNames);
    }

    /** @return array{0:array<int,string>,1:array<int,string>} names of the logins and of the owners the alert plan mentions */
    private function names(): array
    {
        $workspace = app(CurrentWorkspace::class)->get();
        $users = $workspace ? $workspace->users()->pluck('users.name', 'users.id')->all() : [];

        return [$users, Owner::where('active', true)->pluck('name', 'id')->all()];
    }
}
