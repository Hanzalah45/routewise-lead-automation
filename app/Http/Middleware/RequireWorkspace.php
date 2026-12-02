<?php

namespace App\Http\Middleware;

use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages that show customer data need a workspace. A signed-in, verified person who belongs to none yet is sent to create one.
 * While the free trial is over, the app is read-only: reading, exporting nothing new, and managing the account stay possible;
 * changes to leads, rules and sources do not. (Paid plans arrive with billing; until then this is the honest limit.)
 */
class RequireWorkspace
{
    /** Routes that must keep working after the trial ends. */
    private const ALWAYS_ALLOWED = ['logout', 'workspaces.switch', 'workspace.edit', 'workspace.update', 'members.leave', 'billing.checkout', 'billing.portal', 'workspace.sample.remove', 'scoring.simulate'];

    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $this->current->get();
        if (! $workspace) {
            // Someone whose only workspace the platform suspended is told so, rather than being asked to make a new one.
            $suspended = $request->user()?->memberships()->where('status', 'active')->whereHas('workspace', fn ($q) => $q->where('status', 'suspended'))->exists();

            if ($suspended) {
                return response()->view('workspace-suspended', [], 403);
            }

            // The platform operator need not run a company of their own: their home is the super admin dashboard.
            return redirect()->route($request->user()?->is_platform_admin ? 'superadmin.overview' : 'onboarding.create');
        }

        if ($workspace->isReadOnly() && ! $request->isMethodSafe() && ! in_array($request->route()?->getName(), self::ALWAYS_ALLOWED, true)) {
            return back()->with('error', $workspace->plan === 'expired' ? __('Your plan has ended, so this workspace is read-only. Contact us to renew it.') : __('Your free trial has ended, so this workspace is read-only. Choose a plan on the Billing page to continue, or contact us.'));
        }

        return $next($request);
    }
}
