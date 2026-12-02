<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Billing\GrantPlan;
use App\Actions\Platform\SetWorkspaceStatus;
use App\Http\Api\Present;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Workspace;
use App\Services\Platform\PlatformReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The super admin endpoints. Accounts, people and plans only: never a customer's leads or contacts. */
class PlatformController extends ApiController
{
    public function __construct(private readonly PlatformReport $report) {}

    public function overview(): JsonResponse
    {
        return $this->one($this->report->overview());
    }

    public function workspaces(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'plan' => ['nullable', 'string', 'max:20'], 'status' => ['nullable', Rule::in(['active', 'suspended'])], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return $this->paged($this->report->workspaces($data, (int) ($data['per_page'] ?? 25)), fn (Workspace $w) => $this->summary($w) + [
            'members' => (int) $w->members_count, 'leads' => (int) $w->leads_count, 'last_lead_at' => Present::time($w->last_lead_at),
            'admins' => $w->admins->map(fn ($a) => ['name' => $a->name, 'email' => $a->email, 'role' => $a->role])->all(),
        ]);
    }

    public function show(Workspace $workspace): JsonResponse
    {
        $r = $this->report->workspace($workspace);

        return $this->one($this->summary($workspace) + [
            'leads' => $r['leads_total'],
            'members' => $r['members']->map(fn ($m) => ['name' => $m->name, 'email' => $m->email, 'role' => $m->role, 'status' => $m->status, 'two_factor' => $m->two_factor_confirmed_at !== null, 'verified' => $m->email_verified_at !== null])->all(),
            'usage' => $r['usage'],
        ]);
    }

    public function admins(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return $this->paged($this->report->admins($data['q'] ?? null, (int) ($data['per_page'] ?? 25)), fn ($a) => [
            'name' => $a->name, 'email' => $a->email, 'role' => $a->role, 'two_factor' => $a->two_factor_confirmed_at !== null, 'last_sign_in_at' => Present::time($a->last_sign_in_at),
            'workspace' => ['id' => $a->workspace_uuid, 'name' => $a->workspace_name, 'status' => $a->workspace_status, 'plan' => $a->plan],
        ]);
    }

    public function grant(Request $request, Workspace $workspace, GrantPlan $grant): JsonResponse
    {
        $data = $request->validate(['plan' => ['required', 'string', 'max:20'], 'days' => ['required', 'integer', 'min:1', 'max:3660']]);
        $grant->handle($workspace, $data['plan'], (int) $data['days'], 'superadmin-api:'.$request->user()->id);

        return $this->one($this->summary($workspace->refresh()));
    }

    public function suspend(Request $request, Workspace $workspace, SetWorkspaceStatus $status): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return $this->one($this->summary($status->handle($workspace, true, $request->user(), $data['reason'])));
    }

    public function activate(Request $request, Workspace $workspace, SetWorkspaceStatus $status): JsonResponse
    {
        return $this->one($this->summary($status->handle($workspace, false, $request->user())));
    }

    private function summary(Workspace $w): array
    {
        return ['id' => $w->uuid, 'name' => $w->name, 'status' => $w->status, 'plan' => $w->plan, 'trial_ends_at' => Present::time($w->trial_ends_at), 'read_only' => $w->isReadOnly(), 'created_at' => Present::time($w->created_at)];
    }
}
