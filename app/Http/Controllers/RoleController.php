<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustomRole;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The workspace's own roles. Admins and owners only (route-level "manage" gate). A role never sits above manager. */
class RoleController extends Controller
{
    public function index(): View
    {
        return view('roles.index', [
            'planAllows' => app(\App\Services\Billing\Entitlements::class)->allows('custom_roles'),
            'roles' => CustomRole::withCount(['memberships as people' => fn ($q) => $q->where('status', 'active')])->orderBy('name')->get(),
            'full' => CustomRole::count() >= CustomRole::MAX_PER_WORKSPACE,
        ]);
    }

    public function edit(CustomRole $role): View
    {
        abort_unless(app(\App\Services\Billing\Entitlements::class)->allows('custom_roles'), 403, 'Editing custom roles is not part of your plan.');

        return view('roles.edit', ['role' => $role, 'people' => $role->memberships()->where('status', 'active')->count()]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($blocked = $this->planBlock()) {
            return $blocked;
        }
        if (CustomRole::count() >= CustomRole::MAX_PER_WORKSPACE) {
            return back()->with('error', __('A workspace can have at most :max_per_workspace custom roles.', ['max_per_workspace' => CustomRole::MAX_PER_WORKSPACE]));
        }
        $role = CustomRole::create($this->validated($request));
        AuditLog::record('role.created', $request->user(), $role, ['name' => $role->name, 'base' => $role->base_role]);

        return redirect()->route('roles.index')->with('status', __('Role ":name" created. Give it to someone on the People page.', ['name' => $role->name]));
    }

    public function update(Request $request, CustomRole $role): RedirectResponse
    {
        if ($blocked = $this->planBlock()) {
            return $blocked;
        }
        $data = $this->validated($request, $role);
        \Illuminate\Support\Facades\DB::transaction(function () use ($role, $data) {
            $role->update($data);
            // The people who have this role keep the role it sits on in step with it.
            $role->memberships()->where('role', '!=', $role->base_role)->update(['role' => $role->base_role]);
        });
        Access::flush();
        AuditLog::record('role.updated', $request->user(), $role, ['name' => $role->name, 'base' => $role->base_role, 'scope' => $role->scope]);

        return redirect()->route('roles.index')->with('status', __('Role ":name" saved. It applies to its people straight away.', ['name' => $role->name]));
    }

    public function destroy(Request $request, CustomRole $role): RedirectResponse
    {
        $people = $role->memberships()->where('status', 'active')->count();
        if ($people > 0) {
            return back()->with('error', trans_choice('{1} :count person has the role ":name". Give them another role on the People page first.|[0,*] :count people have the role ":name". Give them another role on the People page first.', $people, ['count' => $people, 'name' => $role->name]));
        }
        $role->memberships()->update(['custom_role_id' => null]);   // people who left keep nothing behind
        AuditLog::record('role.deleted', $request->user(), $role, ['name' => $role->name]);
        $role->delete();
        Access::flush();

        return redirect()->route('roles.index')->with('status', __('Role ":name" deleted.', ['name' => $role->name]));
    }

    /** Making or changing roles is part of Growth. Roles that already exist keep working and can be given or deleted on any plan. */
    private function planBlock(): ?RedirectResponse
    {
        return app(\App\Services\Billing\Entitlements::class)->allows('custom_roles')
            ? null : back()->with('error', __('Custom roles are not part of your plan. They are included in Growth: see Plan and usage.'));
    }

    /** @return array<string,mixed> */
    private function validated(Request $request, ?CustomRole $except = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:40'],
            'base_role' => ['required', Rule::in(array_keys(CustomRole::BASES))],
            'scope' => ['required', Rule::in(array_keys(CustomRole::SCOPES))],
        ], ['base_role.in' => __('Choose viewer, member or manager.'), 'scope.in' => __('Choose which leads this role can read.')], ['base_role' => 'starting role', 'scope' => 'leads they can read']);

        $data['name'] = trim($data['name']);
        if (CustomRole::where('name', $data['name'])->when($except, fn ($q) => $q->where('id', '!=', $except->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'You already have a role with this name.']);
        }
        if (in_array(mb_strtolower($data['name']), \App\Models\Workspace::ROLES, true)) {
            throw ValidationException::withMessages(['name' => 'That name is one of the built-in roles. Choose a different name.']);
        }

        foreach (array_keys(CustomRole::SWITCHES) as $switch) {
            $data[$switch] = $request->boolean($switch);
        }
        // A viewer cannot change anything, so switches that change things stay off whatever was sent.
        if ($data['base_role'] === 'viewer') {
            $data['can_review'] = $data['can_delete'] = $data['can_reassign'] = false;
        }

        return $data;
    }
}
