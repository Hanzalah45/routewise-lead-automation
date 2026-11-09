<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Health\HealthCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/health with `Authorization: Bearer <ROUTEWISE_HEALTH_TOKEN>`. Off (404) until a token is configured, 401 without the right one,
 * 503 when the database cannot be read. The answer has counts, ages and yes/no only: never a customer name, address or message.
 * Laravel's own /up stays public and says only that the app boots.
 */
class HealthController extends Controller
{
    public function __invoke(Request $request, HealthCheck $health): JsonResponse
    {
        $token = (string) config('routewise.health.token');
        if (strlen($token) < 24) {
            abort(404);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $report = $health->run();

        return response()->json($report, $report['status'] === 'down' ? 503 : 200, ['Cache-Control' => 'no-store']);
    }
}
