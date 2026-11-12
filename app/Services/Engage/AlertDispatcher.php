<?php

namespace App\Services\Engage;

use App\Models\Lead;
use App\Models\Owner;
use App\Models\OutboxMessage;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Str;

/**
 * Turns one of the three alert moments into outbox messages, following the workspace's AlertPlan. The outbox is what the delivery job
 * turns into real email and Slack posts. A person who is on the list twice (for example the manager is also the assigned owner) gets
 * one email per moment, never two.
 */
class AlertDispatcher
{
    public function __construct(private readonly AlertPlan $plan, private readonly EngageSettings $settings) {}

    /** A new lead was just assigned (or found no owner). */
    public function arrived(Lead $lead): void
    {
        $p = $this->plan->get('arrived');
        $lead->loadMissing('owner');
        $owner = $lead->owner;
        $company = $lead->company ? " ({$lead->company})" : '';

        if ($p['slack'] === 'all' || ($p['slack'] === 'hot' && $lead->tier === 'hot')) {
            $this->slack($lead, $lead->tier === 'hot' ? '#sales-hot-leads' : '#sales-new-leads',
                ($lead->tier === 'hot' ? 'Hot lead' : 'New '.$lead->tier.' lead').": {$lead->fullName()}{$company}",
                "Score {$lead->score}. ".($owner ? "Routed to {$owner->name}." : 'Unassigned.').' '.Str::limit((string) $lead->message, 160));
        }

        $sent = [];
        $subject = "New {$lead->tier} lead assigned: {$lead->fullName()}";
        if ($p['assignee'] && $owner) {
            $this->email($lead, $owner->email, $subject, "{$lead->fullName()} ".($lead->company ? "from {$lead->company} " : '')."was assigned to you (score {$lead->score}).", $sent);
        }
        $others = $owner
            ? "{$lead->fullName()} ".($lead->company ? "from {$lead->company} " : '')."was assigned to {$owner->name} (score {$lead->score})."
            : "{$lead->fullName()} ".($lead->company ? "from {$lead->company} " : '')."is waiting for an owner (score {$lead->score}).";
        foreach ($this->extra($p) as $to) {
            $this->email($lead, $to, $subject, $others, $sent);
        }
    }

    /**
     * The first deadline passed. $newOwner is the owner the lead moved to, or null when nobody else was free or reassigning is switched off.
     */
    public function missedFirst(Lead $lead, ?Owner $previous, ?Owner $newOwner, int $minutes, int $window, bool $reassignOn): void
    {
        $p = $this->plan->get('missed_first');
        $prev = $previous?->name ?? 'The owner';

        if ($p['slack'] === 'all') {
            if ($newOwner) {
                $this->slack($lead, '#sales-escalations', "SLA missed: {$lead->fullName()} reassigned to {$newOwner->name}", "{$prev} did not respond in time. {$newOwner->name} now owns the lead and has {$window} minutes.");
            } elseif (! $reassignOn) {
                $this->slack($lead, '#sales-escalations', "SLA missed: {$lead->fullName()} (not reassigned)", "{$prev} did not respond in time. Reassigning is switched off, so the lead stays with {$prev}, who has {$window} more minutes.");
            } else {
                $this->slack($lead, '#sales-escalations', "SLA missed, nobody to reassign to: {$lead->fullName()}", "{$prev} did not respond in time and no other owner has capacity.");
            }
        }

        $sent = [];
        if ($p['assignee']) {
            if ($newOwner) {
                $this->email($lead, $newOwner->email, "Escalated lead for you: {$lead->fullName()}", "{$lead->fullName()} was waiting for first contact and has been reassigned to you. Please respond within {$window} minutes.", $sent);
            } elseif (! $reassignOn && $previous) {
                $this->email($lead, $previous->email, "No first contact yet: {$lead->fullName()}", "{$lead->fullName()} has had no first contact within {$minutes} minutes. Please respond within {$window} minutes.", $sent);
            }
        }
        if ($p['previous'] && $newOwner && $previous) {
            $this->email($lead, $previous->email, "Lead moved away from you: {$lead->fullName()}", "{$lead->fullName()} had no first contact within {$minutes} minutes and was moved to {$newOwner->name}.", $sent);
        }

        $outcome = $newOwner ? "Reassigned to {$newOwner->name}." : ($reassignOn ? 'Nobody else was available.' : "Reassigning is switched off, so it stays with {$prev}.");
        $body = "{$lead->fullName()} ({$lead->tier}) had no first contact within {$minutes} minutes. {$outcome}";
        if ($p['manager']) {
            $this->email($lead, $this->settings->managerEmail(), "SLA missed: {$lead->fullName()}", $body, $sent);
        }
        foreach ($this->people($p) as $to) {
            $this->email($lead, $to, "SLA missed: {$lead->fullName()}", $body, $sent);
        }
    }

    /** The second deadline passed too. The lead stays where it is. */
    public function missedSecond(Lead $lead): void
    {
        $p = $this->plan->get('missed_second');
        $lead->loadMissing('owner');
        $ownerName = $lead->owner?->name;

        if ($p['slack'] === 'all') {
            $this->slack($lead, '#sales-escalations', "Still unanswered: {$lead->fullName()}", "No first contact after two deadlines. Owner: {$ownerName}.");
        }

        $sent = [];
        $subject = "Still unanswered: {$lead->fullName()}";
        if ($p['assignee'] && $lead->owner) {
            $this->email($lead, $lead->owner->email, $subject, "{$lead->fullName()} has had no first contact after two deadlines. Please respond now.", $sent);
        }
        foreach ($this->extra($p) as $to) {
            $this->email($lead, $to, $subject, "{$lead->fullName()} has had no first contact after two deadlines. Please step in.", $sent);
        }
    }

    /** @return list<string> the manager address (when ticked) followed by the named people */
    private function extra(array $plan): array
    {
        return array_values(array_filter([$plan['manager'] ? $this->settings->managerEmail() : null, ...$this->people($plan)]));
    }

    /** @return list<string> emails of the named people: logins that are still active members of this workspace, and active owners (who may have no login) */
    private function people(array $plan): array
    {
        $workspace = app(CurrentWorkspace::class)->get();
        $emails = [];
        if ($plan['users'] !== [] && $workspace) {
            $emails = $workspace->users()->whereIn('users.id', $plan['users'])->orderBy('users.id')->pluck('users.email')->all();
        }
        if (($plan['owners'] ?? []) !== []) {
            $emails = [...$emails, ...Owner::where('active', true)->whereIn('id', $plan['owners'])->orderBy('id')->pluck('email')->all()];
        }

        return $emails;
    }

    private function slack(Lead $lead, string $channel, string $subject, string $body): void
    {
        OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'slack', 'recipient' => $channel, 'subject' => $subject, 'body' => $body]);
    }

    /** @param array<string,true> $sent addresses already emailed in this moment */
    private function email(Lead $lead, ?string $to, string $subject, string $body, array &$sent): void
    {
        $key = strtolower(trim((string) $to));
        if ($key === '' || isset($sent[$key])) {
            return;
        }
        $sent[$key] = true;
        OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'recipient' => trim((string) $to), 'subject' => $subject, 'body' => $body]);
    }
}
