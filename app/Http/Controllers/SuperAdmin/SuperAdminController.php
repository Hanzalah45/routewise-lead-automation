<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Actions\Billing\GrantPlan;
use App\Actions\Platform\SetWorkspaceStatus;
use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Workspace;
use App\Services\Platform\PlatformCharts;
use App\Services\Platform\PlatformReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The platform operator's screens: every customer's account, people and plan. Never the customers' leads or contacts. */
class SuperAdminController extends Controller
{
    public function __construct(private readonly PlatformReport $report) {}

    public function overview(PlatformCharts $charts): View
    {
        return view('superadmin.overview', ['stats' => $this->report->overview(), 'latest' => $this->report->workspaces([], 8), 'charts' => $charts->build()]);
    }

    public function workspaces(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'plan' => ['nullable', 'string', 'max:20'], 'status' => ['nullable', Rule::in(['active', 'suspended'])]]);

        return view('superadmin.workspaces', ['page' => $this->report->workspaces($filters), 'filters' => $filters, 'plans' => array_keys(config('plans.plans'))]);
    }

    public function show(Workspace $workspace): View
    {
        return view('superadmin.workspace', $this->report->workspace($workspace) + ['grantable' => $this->grantable()]);
    }

    public function admins(Request $request): View
    {
        $term = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;

        return view('superadmin.admins', ['page' => $this->report->admins($term), 'q' => $term]);
    }

    public function grant(Request $request, Workspace $workspace, GrantPlan $grant): RedirectResponse
    {
        $data = $request->validate(['plan' => ['required', Rule::in(array_keys($this->grantable()))], 'days' => ['required', 'integer', 'min:1', 'max:3660']]);
        $grant->handle($workspace, $data['plan'], (int) $data['days'], 'superadmin:'.$request->user()->id);

        return back()->with('status', "Plan \"{$data['plan']}\" given for {$data['days']} days.");
    }

    public function suspend(Request $request, Workspace $workspace, SetWorkspaceStatus $status): RedirectResponse
    {
        $status->handle($workspace, true, $request->user(), $request->validate(['reason' => ['required', 'string', 'max:200']])['reason']);

        return back()->with('status', 'Workspace suspended. Nothing was deleted.');
    }

    public function activate(Request $request, Workspace $workspace, SetWorkspaceStatus $status): RedirectResponse
    {
        $status->handle($workspace, false, $request->user());

        return back()->with('status', 'Workspace switched back on.');
    }

    public function tokens(Request $request): View
    {
        return view('superadmin.tokens', ['tokens' => ApiToken::whereNull('workspace_id')->whereNull('revoked_at')->with('user')->orderByDesc('id')->get()]);
    }

    public function makeToken(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'can_write' => ['nullable', 'boolean'], 'days' => ['required', Rule::in([30, 90, 365])]]);
        [$token, $plain] = ApiToken::issue($request->user(), null, $data['name'], (bool) ($data['can_write'] ?? false), now()->addDays((int) $data['days']));
        AuditLog::record('platform.token_made', $request->user(), $token, ['name' => $token->name]);

        return back()->with('new_token', $plain)->with('status', 'Token made. Copy it now: it is shown only this once.');
    }

    public function revokeToken(Request $request, ApiToken $token): RedirectResponse
    {
        abort_unless($token->workspace_id === null, 404);
        $token->update(['revoked_at' => now()]);
        AuditLog::record('platform.token_revoked', $request->user(), $token, ['name' => $token->name]);

        return back()->with('status', 'Token revoked.');
    }

    /** @return array<string,string> plans that may be given by hand */
    private function grantable(): array
    {
        return collect(config('plans.plans'))->except(['trial', 'expired', 'internal', 'demo'])->map(fn ($p) => $p['name'])->all();
    }
}
