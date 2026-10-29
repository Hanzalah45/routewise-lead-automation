<?php

namespace App\Services\Engage;

use App\Models\Lead;
use App\Models\OutboxMessage;
use App\Services\Crm\CrmException;
use App\Services\Crm\CrmGateway;
use App\Services\Leads\LeadRouter;
use Illuminate\Support\Carbon;

/**
 * Speed to lead. The clock starts when a lead is routed to an owner and stops at the first contact a person records.
 *
 *  - Deadline = minutes for the tier (or the fast-track minutes for buying intent with high urgency), counted in business
 *    hours when those are switched on.
 *  - First missed deadline: the lead is marked breached, reassigned to the next best owner (the CRM owner is updated),
 *    and the manager and the new owner are alerted. The new owner gets a shorter second window.
 *  - Second missed deadline: the manager is alerted again and the clock stops. Nothing is reassigned a second time.
 *  - A late first contact still counts as contact but keeps the "breached" mark, so reports stay honest.
 * Alerts are recorded in the outbox; this application does not send them.
 */
class SlaService
{
    public const NOT_COUNTED = [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD];

    public function __construct(
        private readonly EngageSettings $settings,
        private readonly SlaClock $clock,
        private readonly LeadRouter $router,
    ) {}

    private function crm(): CrmGateway
    {
        return app(CrmGateway::class);   // the current workspace's CRM, resolved when needed
    }

    public function minutesFor(Lead $lead): int
    {
        $tier = $this->settings->slaMinutes($lead->tier);

        return $lead->fast_track ? min($tier, $this->settings->fastTrackMinutes()) : $tier;
    }

    /** Starts the first-response clock for a routed lead. $restart resets a clock that is already running. */
    public function start(Lead $lead, ?Carbon $from = null, bool $restart = false): void
    {
        if (! $lead->owner_id || in_array($lead->status, self::NOT_COUNTED, true)) {
            return;
        }
        if (! $restart && $lead->first_response_due_at !== null) {
            return;
        }

        $minutes = $this->minutesFor($lead);
        $due = $this->clock->dueAt($from ?? $lead->routed_at ?? now(), $minutes);
        $lead->update([
            'first_response_due_at' => $due, 'first_response_at' => null, 'first_response_by' => null, 'first_response_channel' => null,
            'sla_status' => 'pending', 'escalation_level' => 0, 'escalated_at' => null,
        ]);

        $why = $lead->fast_track ? 'fast track: buying intent with high urgency' : "{$lead->tier} lead";
        $lead->record('sla_started', "{$lead->owner?->name} has {$minutes} minute".($minutes === 1 ? '' : 's')." to make first contact ({$why}), due {$due->format('j M, H:i')}.", ['due' => $due->toIso8601String(), 'minutes' => $minutes]);
    }

    /** A person records the first real contact (call, WhatsApp, email). Later calls change nothing. */
    public function markContacted(Lead $lead, string $by, string $channel, ?string $note = null, ?Carbon $at = null): Lead
    {
        if ($lead->first_response_at !== null) {
            return $lead;
        }

        $at ??= now();
        $due = $lead->first_response_due_at;
        $late = $lead->sla_status === 'breached' || ($due !== null && $at->greaterThan($due));
        $minutes = round($lead->received_at->diffInSeconds($at, true) / 60, 1);

        $lead->update(['first_response_at' => $at, 'first_response_by' => $by, 'first_response_channel' => $channel, 'sla_status' => $late ? 'breached' : 'met']);
        $lead->record('contacted', "{$by} made first contact by {$channel} {$minutes} min after the lead arrived".($late ? ' (after the deadline)' : ' (within the deadline)').($note ? ": {$note}" : '.'), ['channel' => $channel]);

        return $lead->refresh();
    }

    /** Escalates every lead whose deadline has passed. Called every minute. @return int leads escalated */
    public function checkDue(?Carbon $now = null, int $limit = 50): int
    {
        $now ??= now();
        $due = Lead::with(['owner', 'source'])->whereNull('first_response_at')->whereIn('sla_status', ['pending', 'breached'])
            ->whereNotNull('first_response_due_at')->where('first_response_due_at', '<=', $now)
            ->whereNotIn('status', self::NOT_COUNTED)->orderBy('first_response_due_at')->limit($limit)->get();

        foreach ($due as $lead) {
            $lead->escalation_level === 0 ? $this->firstEscalation($lead, $now) : $this->managerEscalation($lead, $now);
            $lead->refresh();
            app(\App\Services\Automation\AutomationRunner::class)->dispatch('lead.escalated', $lead, "lead:{$lead->id}:escalated:{$lead->escalation_level}");
        }

        return $due->count();
    }

    private function firstEscalation(Lead $lead, Carbon $now): void
    {
        $previous = $lead->owner;
        $minutes = $this->minutesFor($lead);
        $lead->record('sla_breached', ($previous?->name ?? 'The owner')." did not make first contact within {$minutes} minute".($minutes === 1 ? '' : 's').'.');

        $choice = $this->router->choose($lead, array_filter([$previous?->id]));
        $newOwner = $choice['owner'];
        $window = $this->settings->secondLevelMinutes();
        $next = $this->clock->dueAt($now, $window);

        $lead->update(['sla_status' => 'breached', 'escalation_level' => 1, 'escalated_at' => $now, 'first_response_due_at' => $next, 'owner_id' => $newOwner?->id ?? $lead->owner_id]);

        if ($newOwner) {
            $lead->record('escalated', "Reassigned from {$previous?->name} to {$newOwner->name} ({$choice['reason']}) with {$window} minutes to respond.");
            $this->updateCrmOwner($lead);
            $this->alert($lead, "#sales-escalations", "SLA missed: {$lead->fullName()} reassigned to {$newOwner->name}", "{$previous?->name} did not respond in time. {$newOwner->name} now owns the lead and has {$window} minutes.");
            $this->email($lead, $newOwner->email, "Escalated lead for you: {$lead->fullName()}", "{$lead->fullName()} was waiting for first contact and has been reassigned to you. Please respond within {$window} minutes.");
        } else {
            $lead->record('escalated', "No other owner is available, so the manager was alerted. The current owner has {$window} more minutes.");
            $this->alert($lead, '#sales-escalations', "SLA missed, nobody to reassign to: {$lead->fullName()}", "{$previous?->name} did not respond in time and no other owner has capacity.");
        }
        $this->email($lead, $this->settings->managerEmail(), "SLA missed: {$lead->fullName()}", "{$lead->fullName()} ({$lead->tier}) had no first contact within {$minutes} minutes. ".($newOwner ? "Reassigned to {$newOwner->name}." : 'Nobody else was available.'));
    }

    private function managerEscalation(Lead $lead, Carbon $now): void
    {
        $lead->update(['escalation_level' => 2, 'first_response_due_at' => null, 'escalated_at' => $now]);
        $lead->record('escalated_manager', "Still no first contact after the second deadline. The manager was alerted again; the lead stays with {$lead->owner?->name}.");
        $this->alert($lead, '#sales-escalations', "Still unanswered: {$lead->fullName()}", "No first contact after two deadlines. Owner: {$lead->owner?->name}.");
        $this->email($lead, $this->settings->managerEmail(), "Still unanswered: {$lead->fullName()}", "{$lead->fullName()} has had no first contact after two deadlines. Please step in.");
    }

    private function updateCrmOwner(Lead $lead): void
    {
        if (! $lead->crm_contact_id) {
            return;
        }
        try {
            $this->crm()->upsertContact($lead->refresh()->load('owner', 'source'));
            $lead->record('crm_owner_updated', 'CRM contact owner updated after the escalation.');
        } catch (CrmException $e) {
            $lead->record('crm_owner_update_failed', 'Owner changed here, but the CRM update failed: '.$e->getMessage());
        }
    }

    private function alert(Lead $lead, string $channel, string $subject, string $body): void
    {
        OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'slack', 'recipient' => $channel, 'subject' => $subject, 'body' => $body]);
    }

    private function email(Lead $lead, string $to, string $subject, string $body): void
    {
        OutboxMessage::create(['lead_id' => $lead->id, 'channel' => 'email', 'recipient' => $to, 'subject' => $subject, 'body' => $body]);
    }
}
