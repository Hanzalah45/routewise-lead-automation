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
        $spec = Spec::forAudience($request->getSchemeAndHttpHost().$request->getBaseUrl(), (bool) $request->user()?->is_platform_admin);

        return response()->json($spec, 200, [], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
