<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Settings > API tokens (owners and admins): make a key for the workspace's own tools, see its last use, revoke it. */
class ApiTokenController extends Controller
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function index(): View
    {
        $workspace = $this->current->require();

        return view('settings.api-tokens', ['tokens' => ApiToken::where('workspace_id', $workspace->id)->whereNull('revoked_at')->with('user')->orderByDesc('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $workspace = $this->current->require();
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'access' => ['required', Rule::in(['read', 'write'])], 'days' => ['required', Rule::in([30, 90, 365, 0])]]);
        if (ApiToken::where('workspace_id', $workspace->id)->whereNull('revoked_at')->count() >= ApiToken::MAX_PER_WORKSPACE) {
            return back()->with('error', __('A workspace can have at most :max API tokens. Revoke one first.', ['max' => ApiToken::MAX_PER_WORKSPACE]));
        }
        [$token, $plain] = ApiToken::issue($request->user(), $workspace, $data['name'], $data['access'] === 'write', (int) $data['days'] ? now()->addDays((int) $data['days']) : null);
        AuditLog::record('integration.api_token_made', $request->user(), $token, ['name' => $token->name, 'access' => $data['access']]);

        return redirect()->route('api-tokens.index')->with('new_token', $plain)->with('status', __('Token made. Copy it now: it is shown only this once.'));
    }

    public function destroy(Request $request, int $token): RedirectResponse
    {
        $row = ApiToken::where('workspace_id', $this->current->require()->id)->findOrFail($token);
        $row->update(['revoked_at' => now()]);
        AuditLog::record('integration.api_token_revoked', $request->user(), $row, ['name' => $row->name]);

        return back()->with('status', __('Token revoked. Anything using it stops at once.'));
    }
}
