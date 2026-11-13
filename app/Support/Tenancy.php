<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;

/**
 * Background work has no signed-in user, so it has no workspace either. These helpers find the workspaces that actually have
 * work waiting and run a callback for each one inside CurrentWorkspace::runAs(), so every query in it is scoped.
 *
 * Only workspaces that can really be worked on are returned (active, and not read-only because the trial or plan ended), and the ones whose
 * work has waited longest come first. Otherwise a pile of ended trials with old leftovers could fill the list every minute and starve everybody else.
 */
class Tenancy
{
    /** The workspaces that have work waiting, oldest waiting first, never more than $limit. @return list<int> */
    private static function pick(Builder $query, string $oldestColumn, int $limit): array
    {
        $readOnlyPlans = array_keys(array_filter((array) config('plans.plans'), fn ($p) => (bool) ($p['read_only'] ?? false)));

        return $query->whereIn('workspace_id', Workspace::query()->select('id')->where('status', 'active')->whereNotIn('plan', $readOnlyPlans ?: ['expired'])
            ->where(fn ($w) => $w->where('plan', '!=', 'trial')->orWhereNull('trial_ends_at')->orWhere('trial_ends_at', '>', now())))
            ->toBase()->selectRaw("workspace_id, MIN({$oldestColumn}) as oldest")->groupBy('workspace_id')->orderBy('oldest')->limit($limit)
            ->pluck('workspace_id')->filter()->map(fn ($id) => (int) $id)->all();
    }

    /** Workspaces with a CRM retry that is due. */
    public static function withDueRetries(int $limit = 25): array
    {
        return self::pick(Lead::withoutGlobalScope('workspace')->where('status', Lead::STATUS_RETRYING)->where('next_retry_at', '<=', now()), 'next_retry_at', $limit);
    }

    /** Workspaces with a first-response deadline that has passed. */
    public static function withDueSla(int $limit = 25): array
    {
        return self::pick(Lead::withoutGlobalScope('workspace')->whereNull('closed_at')->whereNull('first_response_at')->whereIn('sla_status', ['pending', 'breached'])
            ->whereNotNull('first_response_due_at')->where('first_response_due_at', '<=', now()), 'first_response_due_at', $limit);
    }

    /** Workspaces with a follow-up that is due and not yet reminded, or overdue past the grace period and not yet escalated. */
    public static function withDueFollowUps(int $limit = 25): array
    {
        $grace = \App\Services\FollowUps\FollowUpMonitor::graceMinutes();

        return self::pick(\App\Models\FollowUp::withoutGlobalScope('workspace')->where('status', 'open')->where('due_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere(fn ($w) => $w->whereNull('escalated_at')->where('due_at', '<=', now()->subMinutes($grace)))), 'due_at', $limit);
    }

    /** Workspaces with a lead copy to an outside tool that is due to be sent. */
    public static function withDueConnectorDeliveries(int $limit = 100): array
    {
        return self::pick(\App\Models\ConnectorDelivery::withoutGlobalScope('workspace')->where(fn ($q) => $q->where('status', 'pending')->where('next_attempt_at', '<=', now())
            ->orWhere(fn ($w) => $w->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10)))), 'COALESCE(next_attempt_at, updated_at)', $limit);
    }

    /** Workspaces with a meeting starting within the reminder window that was not yet announced. */
    public static function withMeetingsSoon(int $limit = 100): array
    {
        return self::pick(\App\Models\Meeting::withoutGlobalScope('workspace')->where('status', 'scheduled')->whereNull('reminded_at')->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addMinutes(\App\Services\Meetings\MeetingReminders::leadMinutes())), 'starts_at', $limit);
    }

    /** Workspaces whose customers who booked on the public page are due a reminder email. */
    public static function withBookingReminders(int $limit = 100): array
    {
        return self::pick(\App\Services\Booking\CustomerReminders::due()->withoutGlobalScope('workspace'), 'starts_at', $limit);
    }

    /** Workspaces with a notification waiting to be delivered. */
    public static function withPendingOutbox(int $limit = 100): array
    {
        return self::pick(\App\Models\OutboxMessage::withoutGlobalScope('workspace')->where('status', 'pending'), 'created_at', $limit);
    }

    /** Workspaces that stored Zoom API credentials, so their call history can be read. */
    public static function withZoomApi(int $limit = 100): array
    {
        return self::pick(\App\Models\Setting::withoutGlobalScope('workspace')->where('key', 'zoom.client_id')->whereNotNull('value')->where('value', '!=', ''), 'id', $limit);
    }

    /**
     * @param  list<int>  $workspaceIds
     * @return int the sum of what the callback returned (for example leads processed)
     */
    public static function each(array $workspaceIds, callable $callback): int
    {
        $total = 0;
        foreach (Workspace::whereIn('id', $workspaceIds)->where('status', 'active')->get() as $workspace) {
            // A workspace whose free trial or plan has ended is read-only: no more automatic reminders, escalations or CRM retries run for it.
            if ($workspace->isReadOnly()) {
                continue;
            }
            $total += (int) app(CurrentWorkspace::class)->runAs($workspace, $callback);
        }

        return $total;
    }
}
