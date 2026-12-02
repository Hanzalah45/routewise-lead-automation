<?php

namespace App\Http\Controllers;

use App\Http\Api\OpenApi\Spec;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The public API reference: the description (openapi.json) and the Swagger page that tries it live. Neither holds any data or secret. */
class ApiDocsController extends Controller
{
    public function page(): View
    {
        return view('api-docs');
    }

    public function spec(Request $request): JsonResponse
    {
        $spec = Spec::build($request->getSchemeAndHttpHost().$request->getBaseUrl());
        // The operator's endpoints are listed only for a signed-in super admin; the public reference is the one customers need.
        if (! $request->user()?->is_platform_admin) {
            $spec['paths'] = array_filter($spec['paths'], fn (string $path) => ! str_starts_with($path, '/admin/'), ARRAY_FILTER_USE_KEY);
            $spec['tags'] = array_values(array_filter($spec['tags'], fn (array $tag) => $tag['name'] !== 'Super admin'));
            unset($spec['components']['schemas']['Admin'], $spec['components']['schemas']['Workspace']);
        }

        return response()->json($spec, 200, [], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
