<?php

namespace App\Services\Engage;

use App\Models\Lead;
use App\Services\Crm\CrmException;
use App\Services\Crm\CrmGateway;
use App\Services\Leads\LeadRouter;
use Illuminate\Support\Carbon;
use App\Support\Say;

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
        private readonly AlertDispatcher $alerts,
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

    /** A moment in the workspace's own time zone, for sentences people read on the lead's history. */
    private function when(Carbon $moment): string
    {
        return app(\App\Support\WorkspaceTime::class)->show($moment, 'j M, H:i');
    }

    /** Starts the first-response clock for a routed lead. $restart resets a clock that is already running. */
    public function start(Lead $lead, ?Carbon $from = null, bool $restart = false): void
    {
        // A lead nobody could take gets a clock too: it is the one most likely to be forgotten. When the deadline passes, the router tries
        // again (someone may be back from leave) and the manager address is told.
        if (in_array($lead->status, self::NOT_COUNTED, true)) {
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
        $p = ['why' => $why, 'when' => $this->when($due)];
        $say = match (true) {
            $lead->owner !== null && $minutes === 1 => Say::t(':name has 1 minute to make first contact (:why), due :when.', $p + ['name' => $lead->owner->name], ['why']),
            $lead->owner !== null => Say::t(':name has :count minutes to make first contact (:why), due :when.', $p + ['name' => $lead->owner->name, 'count' => $minutes], ['why']),
            $minutes === 1 => Say::t('Nobody has this lead yet. It needs 1 minute to make first contact (:why), due :when.', $p, ['why']),
            default => Say::t('Nobody has this lead yet. It needs :count minutes to make first contact (:why), due :when.', $p + ['count' => $minutes], ['why']),
        };
        $lead->record('sla_started', $say, ['due' => $due->toIso8601String(), 'minutes' => $minutes]);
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
        $p = ['by' => $by, 'channel' => $channel, 'minutes' => (string) $minutes, 'note' => (string) $note];
        $say = match (true) {
            $late && (bool) $note => Say::t(':by made first contact by :channel :minutes min after the lead arrived (after the deadline): :note', $p, ['channel']),
            $late => Say::t(':by made first contact by :channel :minutes min after the lead arrived (after the deadline).', $p, ['channel']),
            (bool) $note => Say::t(':by made first contact by :channel :minutes min after the lead arrived (within the deadline): :note', $p, ['channel']),
            default => Say::t(':by made first contact by :channel :minutes min after the lead arrived (within the deadline).', $p, ['channel']),
        };
        $lead->record('contacted', $say, ['channel' => $channel]);

        return $lead->refresh();
    }

    /** Escalates every lead whose deadline has passed. Called every minute. @return int leads escalated */
    public function checkDue(?Carbon $now = null, int $limit = 50): int
    {
        $now ??= now();
        $due = Lead::with(['owner', 'source'])->whereNull('closed_at')->whereNull('first_response_at')->whereIn('sla_status', ['pending', 'breached'])
            ->whereNotNull('first_response_due_at')->where('first_response_due_at', '<=', $now)
            ->whereNotIn('status', self::NOT_COUNTED)->orderByRaw('first_response_due_at IS NOT NULL')->orderBy('first_response_due_at')->limit($limit)->get();

        $done = 0;
        foreach ($due as $candidate) {
            // One escalation at a time per lead, and the lead is read again under the lock: if a person made contact, or another run
            // escalated it, between the list above and now, nothing happens. So two overlapping runs cannot alert twice or move a lead
            // that was just answered.
            $lock = \Illuminate\Support\Facades\Cache::lock("sla-escalate:{$candidate->id}", 60);
            if (! $lock->get()) {
                continue;
            }
            try {
                $lead = Lead::with(['owner', 'source'])->find($candidate->id);
                if (! $lead || $lead->first_response_at !== null || $lead->escalation_level !== $candidate->escalation_level
                    || $lead->first_response_due_at === null || $lead->first_response_due_at->greaterThan($now)) {
                    continue;
                }
                $lead->escalation_level === 0 ? $this->firstEscalation($lead, $now) : $this->managerEscalation($lead, $now);
                $lead->refresh();
                $done++;
                app(\App\Services\Automation\AutomationRunner::class)->dispatch('lead.escalated', $lead, "lead:{$lead->id}:escalated:{$lead->escalation_level}");
            } finally {
                $lock->release();
            }
        }

        return $done;
    }

    private function firstEscalation(Lead $lead, Carbon $now): void
    {
        $previous = $lead->owner;
        $minutes = $this->minutesFor($lead);
        $lead->record('sla_breached', match (true) {
            $previous !== null && $minutes === 1 => Say::t(':name did not make first contact within 1 minute.', ['name' => $previous->name]),
            $previous !== null => Say::t(':name did not make first contact within :count minutes.', ['name' => $previous->name, 'count' => $minutes]),
            $minutes === 1 => Say::t('Nobody made first contact, and nobody had the lead, within 1 minute.'),
            default => Say::t('Nobody made first contact, and nobody had the lead, within :count minutes.', ['count' => $minutes]),
        });

        $reassignOn = $this->settings->reassignOnMiss();
        // The reassign switch is about moving a lead away from the person who has it; a lead nobody has is always offered to the router again.
        $choice = ($reassignOn || ! $previous) ? $this->router->choose($lead, array_filter([$previous?->id])) : ['owner' => null, 'reason' => ''];
        $newOwner = $choice['owner'];
        $window = $this->settings->secondLevelMinutes();
        $next = $this->clock->dueAt($now, $window);

        // The new deadline, the history and the queued alerts are written together: a crash in between cannot leave a lead marked as
        // escalated with no alert behind it (the next run would never retry it).
        \Illuminate\Support\Facades\DB::transaction(function () use ($lead, $previous, $newOwner, $choice, $reassignOn, $minutes, $window, $next, $now) {
            $lead->update(['sla_status' => 'breached', 'escalation_level' => 1, 'escalated_at' => $now, 'first_response_due_at' => $next, 'owner_id' => $newOwner?->id ?? $lead->owner_id]);
            if ($newOwner) {   // reminders already planned for this lead go to the person who now has it, not to the one who just missed the deadline
                \App\Models\FollowUp::where('lead_id', $lead->id)->where('status', 'open')->update(['owner_id' => $newOwner->id]);
            }

            if ($newOwner) {
                $lead->record('escalated', $previous
                    ? Say::t('Reassigned from :from to :to (:reason) with :window minutes to respond.', ['from' => $previous->name, 'to' => $newOwner->name, 'reason' => $choice['reason'], 'window' => $window])
                    : Say::t('Given to :to (:reason) with :window minutes to respond.', ['to' => $newOwner->name, 'reason' => $choice['reason'], 'window' => $window]));
            } elseif (! $previous) {
                $lead->record('escalated', Say::t('Still nobody is available, so the lead stays unassigned. The next deadline is in :window minutes.', ['window' => $window]));
            } elseif (! $reassignOn) {
                $lead->record('escalated', Say::t('Reassigning is switched off, so :name keeps the lead and has :window more minutes.', ['name' => $previous->name, 'window' => $window]));
            } else {
                $lead->record('escalated', Say::t('No other owner is available, so :name keeps the lead and has :window more minutes.', ['name' => $previous->name, 'window' => $window]));
            }
            $this->recordAlerts($lead, $this->alerts->missedFirst($lead->refresh(), $previous, $newOwner, $minutes, $window, $reassignOn));
        });

        if ($newOwner) {
            $this->updateCrmOwner($lead);   // outside the transaction: it calls an outside service
        }
    }

    private function managerEscalation(Lead $lead, Carbon $now): void
    {
        // A lead that is STILL nobody's gets one more try: someone may be back from leave, or newly added. They get it with a fresh
        // deadline, exactly as if it had just arrived.
        if (! $lead->owner_id && ($choice = $this->router->choose($lead))['owner'] !== null) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($lead, $choice, $now) {
                $lead->update(['owner_id' => $choice['owner']->id, 'routed_at' => $now]);
                \App\Models\FollowUp::where('lead_id', $lead->id)->where('status', 'open')->update(['owner_id' => $choice['owner']->id]);
                $lead->record('routed', Say::t('Nobody had this lead until now. :reason', ['reason' => $choice['reason']]));
                $this->start($lead->refresh(), $now, true);
                $this->alerts->arrived($lead->refresh());
            });
            $this->updateCrmOwner($lead);

            return;
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($lead, $now) {
            $lead->update(['escalation_level' => 2, 'first_response_due_at' => null, 'escalated_at' => $now]);
            $lead->record('escalated_manager', $lead->owner
                ? Say::t('Still no first contact after the second deadline. The lead stays with :name.', ['name' => $lead->owner->name])
                : Say::t('Still no first contact after the second deadline. The lead is still unassigned.'));
            $this->recordAlerts($lead, $this->alerts->missedSecond($lead));
        });
    }

    /** The history says what was queued, who was skipped and why. It never claims delivery: that is a separate job. */
    private function recordAlerts(Lead $lead, array $result): void
    {
        $lead->record('alerts_queued', AlertDispatcher::describe($result));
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
            $lead->record('crm_owner_update_failed', Say::t('Owner changed here, but the CRM update failed: :error', ['error' => $e->getMessage()]));
        }
    }

}
