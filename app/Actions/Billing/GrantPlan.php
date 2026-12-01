<?php

namespace App\Actions\Billing;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\BillingEvent;
use App\Models\Subscription;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * An operator gives a workspace a plan for a period (for example after an invoice is paid outside the app). The plan takes effect
 * at once and ends by itself when the period does. This is the only way a plan changes today, because no payment provider is connected.
 */
class GrantPlan
{
    /** @param  Workspace  $workspace  @param  int  $days  length of the paid period */
    public function handle(Workspace $workspace, string $planKey, int $days, string $reference = 'manual'): Subscription
    {
        $plan = config("plans.plans.{$planKey}");
        if (! $plan || in_array($planKey, ['trial', 'expired', 'internal', 'demo'], true)) {
            throw RuleViolation::because(__('":plan" is not a plan that can be granted. Choose: :plans.', ['plan' => $planKey, 'plans' => implode(', ', array_diff(array_keys(config('plans.plans')), ['trial', 'expired', 'internal', 'demo']))]));
        }
        if ($days < 1 || $days > 3660) {
            throw RuleViolation::because(__('The period must be between 1 and 3660 days.'));
        }

        return DB::transaction(function () use ($workspace, $planKey, $days, $reference) {
            $subscription = Subscription::updateOrCreate(['workspace_id' => $workspace->id], [
                'plan_key' => $planKey, 'status' => 'active', 'provider' => 'manual', 'provider_reference' => $reference,
                'current_period_ends_at' => now()->addDays($days), 'canceled_at' => null,
            ]);
            $workspace->forceFill(['plan' => $planKey, 'trial_ends_at' => null])->save();

            BillingEvent::record('plan_granted', $workspace, ['plan' => $planKey, 'days' => $days, 'reference' => $reference]);
            AuditLog::record('billing.plan_granted', null, $workspace, ['plan' => $planKey, 'days' => $days], $workspace);

            return $subscription;
        });
    }
}
