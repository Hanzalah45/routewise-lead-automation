<?php

namespace App\Actions\Billing;

use App\Models\AuditLog;
use App\Models\BillingEvent;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;

/** Ends paid periods that have run out: the workspace becomes read-only, and nothing is deleted. */
class ExpireSubscriptions
{
    /** @return int number of workspaces moved to "expired" */
    public function handle(): int
    {
        $due = Subscription::with('workspace')->whereIn('status', ['active', 'past_due', 'canceled'])->whereNotNull('current_period_ends_at')->where('current_period_ends_at', '<=', now())->get();

        foreach ($due as $subscription) {
            DB::transaction(function () use ($subscription) {
                $subscription->update(['status' => 'expired']);
                $workspace = $subscription->workspace;
                if ($workspace && $workspace->plan === $subscription->plan_key) {
                    $workspace->forceFill(['plan' => 'expired'])->save();
                    BillingEvent::record('subscription_expired', $workspace, ['plan' => $subscription->plan_key]);
                    AuditLog::record('billing.plan_expired', null, $workspace, ['plan' => $subscription->plan_key], $workspace);
                }
            });
        }

        return $due->count();
    }
}
