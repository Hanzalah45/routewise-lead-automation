<?php

namespace App\Http\Middleware;

use App\Http\Api\ApiError;
use App\Models\ApiToken;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs an API request in with "Authorization: Bearer hz_...". A workspace token acts for its workspace as the person who made it, with that
 * person's current role: if they lose the role or leave, the token loses it too. Reading needs any role; changing anything needs a token that
 * may write, a role of member or above, and a workspace that is not read-only. A platform token works only for a super admin.
 */
class ApiAuthenticate
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next, string $scope = 'workspace'): Response
    {
        $request->attributes->set('api', true);
        $request->headers->set('Accept', 'application/json');

        $token = ApiToken::findByPlain($request->bearerToken());
        if (! $token || ! $token->isUsable() || ! ($user = $token->user) || ! $user->hasVerifiedEmail()) {
            return ApiError::response(401, 'unauthenticated', 'Send a valid API token in the Authorization header: Bearer hz_...', headers: ['WWW-Authenticate' => 'Bearer']);
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('api_token', $token);
        $writes = ! $request->isMethodSafe();

        if ($writes && ! $token->can_write) {
            return ApiError::response(403, 'token_read_only', 'This token can only read. Make a token that may also write.');
        }

        if ($scope === 'platform') {
            if ($token->workspace_id !== null || ! $user->is_platform_admin) {
                return ApiError::response(403, 'forbidden', 'This endpoint needs a super admin token.');
            }
            $this->touch($token);

            return $next($request);
        }

        $workspace = $token->workspace;
        if (! $workspace) {
            return ApiError::response(403, 'forbidden', 'This is a super admin token. Use a workspace token for workspace data.');
        }
        if (! $workspace->isActive()) {
            return ApiError::response(403, 'workspace_suspended', 'This workspace is not active.');
        }

        return $this->current->runAs($workspace, function () use ($request, $next, $user, $workspace, $token, $writes) {
            if ($user->roleIn($workspace) === null) {
                return ApiError::response(401, 'unauthenticated', 'The person who made this token no longer belongs to this workspace.');
            }
            if ($writes && ! $user->canAct()) {
                return ApiError::response(403, 'forbidden', 'Your role may only read.');
            }
            if ($writes && $workspace->isReadOnly()) {
                return ApiError::response(402, 'workspace_read_only', 'The trial or plan has ended, so this workspace is read-only.');
            }
            $this->touch($token);

            return $next($request);
        });
    }

    private function touch(ApiToken $token): void
    {
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }
}
