<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\MockCrm\MockCrmApi;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** HTTP face of the bundled Mock CRM, for curl, n8n or an HttpTransport pointed at this app. */
class MockCrmController extends Controller
{
    public function __invoke(Request $request, string $path, MockCrmApi $api): JsonResponse
    {
        // The bundled Mock CRM belongs to a workspace: the caller names it (its uuid) in X-Routewise-Workspace.
        $workspace = Workspace::where('uuid', (string) $request->header('X-Routewise-Workspace'))->first();
        if (! $workspace) {
            return response()->json(['error' => 'workspace_required', 'message' => 'Send the workspace id in the X-Routewise-Workspace header.'], 400);
        }

        return app(CurrentWorkspace::class)->runAs($workspace, fn () => $this->respond($request, $path, $api));
    }

    private function respond(Request $request, string $path, MockCrmApi $api): JsonResponse
    {
        $headers = collect($request->headers->all())->mapWithKeys(fn ($v, $k) => [strtolower($k) => (string) ($v[0] ?? '')])->all();
        $body = $request->isMethod('GET') ? $request->query() : (array) $request->json()->all();

        $response = $api->handle($request->method(), '/'.$path, $body, $headers);

        return response()->json($response->body, $response->status)->withHeaders(array_filter($response->headers));
    }
}
