<?php

namespace App\Actions\Team;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Owner;
use App\Models\WorkspaceUser;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;

/**
 * Access ends at once; the person's "current workspace" is cleared so their next request lands in one they still belong to.
 * If the person had an owner profile, it is paused (no new leads are routed to it) and unlinked from the login. The leads it already holds
 * stay with it until a manager hands them over from the Owners page: nothing is moved silently, and the audit log says how many are waiting.
 */
class EndMembership
{
    public function handle(WorkspaceUser $membership): void
    {
        DB::transaction(function () use ($membership) {
            $membership->update(['status' => 'revoked']);
            $membership->user?->forceFill(['current_workspace_id' => null])->save();

            app(CurrentWorkspace::class)->runAs($membership->workspace_id, function () use ($membership) {
                $owner = Owner::where('user_id', $membership->user_id)->first();
                if (! $owner) {
                    return;
                }
                $owner->update(['active' => false, 'user_id' => null]);
                $waiting = Lead::where('owner_id', $owner->id)->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE])->count();
                AuditLog::record('owner.paused_on_removal', null, $owner, ['leads_waiting' => $waiting]);
                app(\App\Support\RecordVisibility::class)->flush();
            });
        });
    }
}
