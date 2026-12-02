<?php

namespace App\Services\Platform;

use App\Models\AuditLog;
use App\Models\BillingEvent;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Billing\Entitlements;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the super admin sees about every customer: accounts, people, plans and how much of each plan is used. Only counts of what customers
 * keep, never the content: no lead, contact, message or note ever leaves a workspace through here (the privacy policy promises that).
 */
class PlatformReport
{
    public function __construct(private readonly CurrentWorkspace $current, private readonly Entitlements $entitlements) {}

    /** @return array<string,mixed> */
    public function overview(): array
    {
        $since = now()->subDays(30);

        return [
            'workspaces' => Workspace::count(),
            'active_workspaces' => Workspace::where('status', 'active')->count(),
            'suspended_workspaces' => Workspace::where('status', 'suspended')->count(),
            'new_workspaces_30_days' => Workspace::where('created_at', '>=', $since)->count(),
            'users' => User::count(),
            'verified_users' => User::whereNotNull('email_verified_at')->count(),
            'leads_total' => DB::table('leads')->count(),
            'leads_30_days' => DB::table('leads')->where('received_at', '>=', $since)->count(),
            'by_plan' => Workspace::selectRaw('plan, count(*) c')->groupBy('plan')->orderBy('plan')->pluck('c', 'plan')->all(),
        ];
    }

    /** @param  array{q?:?string,plan?:?string,status?:?string}  $filters */
    public function workspaces(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $query = Workspace::query()
            ->select('workspaces.*')
            ->selectSub(DB::table('workspace_user')->whereColumn('workspace_id', 'workspaces.id')->where('status', 'active')->selectRaw('count(*)'), 'members_count')
            ->selectSub(DB::table('leads')->whereColumn('workspace_id', 'workspaces.id')->selectRaw('count(*)'), 'leads_count')
            ->selectSub(DB::table('leads')->whereColumn('workspace_id', 'workspaces.id')->selectRaw('max(received_at)'), 'last_lead_at')
            ->orderByDesc('workspaces.created_at')->orderByDesc('workspaces.id');

        if ($term = trim((string) ($filters['q'] ?? ''))) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
            $query->where(fn ($q) => $q->whereRaw("lower(workspaces.name) like ? escape '!'", [$like])->orWhereExists(fn ($e) => $e->from('workspace_user')
                ->join('users', 'users.id', '=', 'workspace_user.user_id')->whereColumn('workspace_user.workspace_id', 'workspaces.id')->where('workspace_user.status', 'active')
                ->where(fn ($u) => $u->whereRaw("lower(users.email) like ? escape '!'", [$like])->orWhereRaw("lower(users.name) like ? escape '!'", [$like]))));
        }
        if (! empty($filters['plan'])) {
            $query->where('plan', $filters['plan']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $page = $query->paginate($perPage)->withQueryString();
        $admins = $this->adminsOf(collect($page->items())->pluck('id')->all());
        collect($page->items())->each(fn (Workspace $w) => $w->setAttribute('admins', $admins->get($w->id, collect())->values()));

        return $page;
    }

    /** Owners and admins of the given workspaces. @return Collection<int,Collection<int,object>> */
    private function adminsOf(array $workspaceIds): Collection
    {
        return DB::table('workspace_user')->join('users', 'users.id', '=', 'workspace_user.user_id')
            ->whereIn('workspace_user.workspace_id', $workspaceIds)->where('workspace_user.status', 'active')->whereIn('workspace_user.role', ['owner', 'admin'])
            ->orderByRaw("case workspace_user.role when 'owner' then 0 else 1 end")->orderBy('users.name')
            ->get(['workspace_user.workspace_id', 'users.name', 'users.email', 'workspace_user.role'])->groupBy('workspace_id');
    }

    /** @return array<string,mixed> */
    public function workspace(Workspace $workspace): array
    {
        $members = DB::table('workspace_user')->join('users', 'users.id', '=', 'workspace_user.user_id')->where('workspace_user.workspace_id', $workspace->id)
            ->orderByRaw("case workspace_user.role when 'owner' then 0 when 'admin' then 1 when 'manager' then 2 when 'member' then 3 else 4 end")->orderBy('users.name')
            ->get(['users.name', 'users.email', 'users.two_factor_confirmed_at', 'users.email_verified_at', 'workspace_user.role', 'workspace_user.status']);

        $usage = $this->current->runAs($workspace, function () use ($workspace) {
            return collect(['members' => 'Team members', 'leads_per_month' => 'Leads this month', 'sources' => 'Lead sources', 'contacts' => 'Contacts', 'automations' => 'Automations'])
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'used' => $this->entitlements->usage($key, $workspace), 'limit' => $this->entitlements->limit($key, $workspace)])
                ->values()->all();
        });

        return [
            'workspace' => $workspace,
            'members' => $members,
            'usage' => $usage,
            'subscription' => Subscription::withoutGlobalScopes()->where('workspace_id', $workspace->id)->first(),
            'leads_total' => DB::table('leads')->where('workspace_id', $workspace->id)->count(),
            'billing' => BillingEvent::withoutGlobalScopes()->where('workspace_id', $workspace->id)->orderByDesc('id')->limit(10)->get(),
            'actions' => AuditLog::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->where(fn ($q) => $q->where('action', 'like', 'platform.%')->orWhere('action', 'like', 'billing.%'))->orderByDesc('id')->limit(20)->get(),
        ];
    }

    /** Every person who is an owner or admin somewhere. */
    public function admins(?string $term = null, int $perPage = 25): LengthAwarePaginator
    {
        $query = DB::table('workspace_user')->join('users', 'users.id', '=', 'workspace_user.user_id')->join('workspaces', 'workspaces.id', '=', 'workspace_user.workspace_id')
            ->where('workspace_user.status', 'active')->whereIn('workspace_user.role', ['owner', 'admin'])
            ->select(['users.name', 'users.email', 'users.two_factor_confirmed_at', 'users.email_verified_at', 'workspace_user.role', 'workspaces.uuid as workspace_uuid', 'workspaces.name as workspace_name', 'workspaces.status as workspace_status', 'workspaces.plan'])
            ->selectSub(DB::table('audit_logs')->whereColumn('audit_logs.user_id', 'users.id')->where('action', 'auth.login')->selectRaw('max(created_at)'), 'last_sign_in_at')
            ->orderBy('users.email')->orderBy('workspaces.name');
        if ($term = trim((string) $term)) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
            $query->where(fn ($q) => $q->whereRaw("lower(users.email) like ? escape '!'", [$like])->orWhereRaw("lower(users.name) like ? escape '!'", [$like])->orWhereRaw("lower(workspaces.name) like ? escape '!'", [$like]));
        }

        return $query->paginate($perPage)->withQueryString();
    }
}
