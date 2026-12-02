<?php

namespace App\Http\Controllers\Api\V1\Extras;

use App\Http\Api\PresentExtras;
use App\Http\Controllers\RoleController;
use App\Models\CustomRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The workspace's own roles (admins and owners). Plan and role rules are the screen's. */
class RolesController extends ExtrasController
{
    public function index(): JsonResponse
    {
        return $this->many(CustomRole::orderBy('name')->get()->map([PresentExtras::class, 'role']));
    }

    public function store(Request $request, RoleController $screen): JsonResponse
    {
        $this->screen(fn () => $screen->store($request));

        return $this->created(PresentExtras::role(CustomRole::orderByDesc('id')->firstOrFail()));
    }

    /** Only the fields sent change. */
    public function update(Request $request, CustomRole $role, RoleController $screen): JsonResponse
    {
        $request->merge(array_diff_key($role->only(['name', 'base_role', 'scope', ...array_keys(CustomRole::SWITCHES)]), $request->all()));
        $this->screen(fn () => $screen->update($request, $role));

        return $this->one(PresentExtras::role($role->refresh()));
    }

    public function destroy(Request $request, CustomRole $role, RoleController $screen): JsonResponse
    {
        return $this->done($this->screen(fn () => $screen->destroy($request, $role)));
    }
}
