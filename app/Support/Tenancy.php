<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\Workspace;

/**
 * Background work has no signed-in user, so it has no workspace either. These helpers find the workspaces that actually have
 * work waiting and run a callback for each one inside CurrentWorkspace::runAs(), so every query in it is scoped.
 */
class Tenancy
{
    /** Workspaces with a CRM retry that is due. */
    public static function withDueRetries(int $limit = 25): array
    {
        return Lead::withoutGlobalScope('workspace')->where('status', Lead::STATUS_RETRYING)->where('next_retry_at', '<=', now())
            ->distinct()->limit($limit)->pluck('workspace_id')->filter()->all();
    }

    /** Workspaces with a first-response deadline that has passed. */
    public static function withDueSla(int $limit = 25): array
    {
        return Lead::withoutGlobalScope('workspace')->whereNull('closed_at')->whereNull('first_response_at')->whereIn('sla_status', ['pending', 'breached'])
            ->whereNotNull('first_response_due_at')->where('first_response_due_at', '<=', now())
            ->distinct()->limit($limit)->pluck('workspace_id')->filter()->all();
    }

    /** Workspaces with a follow-up that is due and not yet reminded, or overdue past the grace period and not yet escalated. */
    public static function withDueFollowUps(int $limit = 25): array
    {
        $grace = \App\Services\FollowUps\FollowUpMonitor::graceMinutes();

        return \App\Models\FollowUp::withoutGlobalScope('workspace')->where('status', 'open')->where('due_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere(fn ($w) => $w->whereNull('escalated_at')->where('due_at', '<=', now()->subMinutes($grace))))
            ->distinct()->limit($limit)->pluck('workspace_id')->filter()->all();
    }

    /** Workspaces with a lead copy to an outside tool that is due to be sent. */
    public static function withDueConnectorDeliveries(int $limit = 100): array
    {
        return \App\Models\ConnectorDelivery::withoutGlobalScope('workspace')->where(fn ($q) => $q->where('status', 'pending')->where('next_attempt_at', '<=', now())
            ->orWhere(fn ($w) => $w->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))))->distinct()->limit($limit)->pluck('workspace_id')->filter()->all();
    }

    /** Workspaces with a meeting starting within the reminder window that was not yet announced. */
    public static function withMeetingsSoon(int $limit = 100): array
    {
        return \App\Models\Meeting::withoutGlobalScope('workspace')->where('status', 'scheduled')->whereNull('reminded_at')->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addMinutes(\App\Services\Meetings\MeetingReminders::leadMinutes()))->distinct()->limit($limit)->pluck('workspace_id')->filter()->all();
    }

    /** Workspaces with a notification waiting to be delivered. */
    public static function withPendingOutbox(int $limit = 100): array
    {
        return \App\Models\OutboxMessage::withoutGlobalScope('workspace')->where('status', 'pending')->distinct()->limit($limit)->pluck('workspace_id')->filter()->all();
    }

    /** Workspaces that stored Zoom API credentials, so their call history can be read. */
    public static function withZoomApi(int $limit = 100): array
    {
        return \App\Models\Setting::withoutGlobalScope('workspace')->where('key', 'zoom.client_id')->whereNotNull('value')->where('value', '!=', '')
            ->limit($limit)->pluck('workspace_id')->filter()->all();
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
