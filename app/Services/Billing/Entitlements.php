<?php

namespace App\Services\Billing;

use App\Exceptions\LimitReached;
use App\Models\Contact;
use App\Models\Invitation;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Workspace;
use App\Models\WorkspaceUser;
use App\Support\CurrentWorkspace;

/**
 * What the current workspace's plan allows, and how much of it is used. This is the one place limits are decided; actions and the
 * intake endpoint ask it, so a limit holds no matter which screen or API call tried to go past it.
 */
class Entitlements
{
    private const WHAT = ['members' => 'team members', 'leads_per_month' => 'leads a month', 'sources' => 'lead sources', 'contacts' => 'contacts', 'automations' => 'automations'];

    public function __construct(private readonly CurrentWorkspace $current) {}

    /** @return array<string,mixed> the plan definition from config/plans.php */
    public function plan(?Workspace $workspace = null): array
    {
        $workspace ??= $this->current->require();

        return config("plans.plans.{$workspace->plan}") ?? config('plans.plans.expired');
    }

    /** Whether the plan includes a feature (see "feature_labels" in config/plans.php). A feature a plan does not list is not included. */
    public function allows(string $feature, ?Workspace $workspace = null): bool
    {
        return (bool) ($this->plan($workspace)['features'][$feature] ?? false);
    }

    /** @return int|null null means unlimited */
    public function limit(string $key, ?Workspace $workspace = null): ?int
    {
        return $this->plan($workspace)['limits'][$key] ?? null;
    }

    /** Usage is counted inside the workspace, so it can never include another customer's records. */
    public function usage(string $key, ?Workspace $workspace = null): int
    {
        $workspace ??= $this->current->require();

        return $this->current->runAs($workspace, fn () => match ($key) {
            'members' => WorkspaceUser::where('status', 'active')->where('workspace_id', $workspace->id)->count()
                + Invitation::where('workspace_id', $workspace->id)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count(),
            // Repeats, spam and people who did not agree to be contacted are not new enquiries: counting them would let anyone who can post to a public form
            // use up a business's monthly allowance and make real leads get refused.
            'leads_per_month' => Lead::where('received_at', '>=', now()->startOfMonth())->whereNotIn('status', [Lead::STATUS_DUPLICATE, Lead::STATUS_SPAM, Lead::STATUS_HELD])->count(),
            'sources' => LeadSource::where('kind', 'webhook')->count(),   // the hidden Manual source is not an endpoint the plan limits
            'contacts' => Contact::count(),
            'automations' => \App\Models\Automation::count(),
            default => 0,
        });
    }

    public function remaining(string $key, ?Workspace $workspace = null): ?int
    {
        $limit = $this->limit($key, $workspace);

        return $limit === null ? null : max(0, $limit - $this->usage($key, $workspace));
    }

    public function canAdd(string $key, int $count = 1, ?Workspace $workspace = null): bool
    {
        $remaining = $this->remaining($key, $workspace);

        return $remaining === null || $remaining >= $count;
    }

    /** @throws LimitReached */
    public function ensureCanAdd(string $key, int $count = 1, ?Workspace $workspace = null): void
    {
        if (! $this->canAdd($key, $count, $workspace)) {
            throw LimitReached::for($key, (int) $this->limit($key, $workspace), self::WHAT[$key] ?? $key);
        }
    }

    /** @return list<array{key:string,label:string,usage:int,limit:?int,percent:?int}> for the Billing page */
    public function report(?Workspace $workspace = null): array
    {
        return collect(config('plans.limit_labels'))->map(function (string $label, string $key) use ($workspace) {
            $limit = $this->limit($key, $workspace);
            $usage = $this->usage($key, $workspace);

            return ['key' => $key, 'label' => $label, 'usage' => $usage, 'limit' => $limit, 'percent' => $limit ? min(100, (int) round($usage / $limit * 100)) : ($limit === 0 ? 100 : null)];
        })->values()->all();
    }
}
