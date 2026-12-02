<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Billing\Entitlements;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Who the token is: useful to check that a key works, and what it may do. */
class MeController extends ApiController
{
    public function __invoke(Request $request, CurrentWorkspace $current, Entitlements $entitlements): JsonResponse
    {
        $workspace = $current->require();
        $user = $request->user();

        return $this->one([
            'user' => ['name' => $user->name, 'email' => $user->email, 'role' => $user->roleIn($workspace)],
            'workspace' => ['id' => $workspace->uuid, 'name' => $workspace->name, 'plan' => $workspace->plan, 'read_only' => $workspace->isReadOnly()],
            'token' => ['can_write' => $request->attributes->get('api_token')->can_write],
        ]);
    }
}
