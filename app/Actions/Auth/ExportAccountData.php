<?php

namespace App\Actions\Auth;

use App\Models\AuditLog;
use App\Models\User;

/**
 * Everything the app holds about one person as a person: their profile, which workspaces they belong to and in what role,
 * and the security events recorded against them. Workspace business data (leads, calls) belongs to the workspace, not to the
 * person, so it is exported by that workspace's own admins and is not included. Secrets (password hash, authenticator key,
 * recovery code hashes, remember token) are never in it.
 */
class ExportAccountData
{
    /** @return array<string,mixed> */
    public function handle(User $user): array
    {
        $memberships = $user->memberships()->with('workspace:id,name,slug,status')->orderBy('id')->get();

        $events = AuditLog::withoutGlobalScopes()->where('user_id', $user->id)->orderBy('id')->limit(5000)->get(['action', 'workspace_id', 'ip', 'meta', 'created_at']);

        AuditLog::record('account.data_exported', $user, null, [], $user->currentWorkspace());

        return [
            'exported_at' => now()->toIso8601String(),
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
                'two_factor_enabled' => $user->hasTwoFactor(),
                'unused_recovery_codes' => count($user->two_factor_recovery_codes ?? []),
            ],
            'workspaces' => $memberships->map(fn ($m) => [
                'name' => $m->workspace?->name,
                'role' => $m->role,
                'status' => $m->status,
                'member_since' => $m->created_at?->toIso8601String(),
            ])->all(),
            'security_events' => $events->map(fn ($e) => [
                'at' => $e->created_at?->toIso8601String(),
                'action' => $e->action,
                'ip' => $e->ip,
                'details' => $e->meta,
            ])->all(),
        ];
    }
}
