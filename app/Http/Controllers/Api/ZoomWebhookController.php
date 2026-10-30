<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Calls\ZoomConnection;
use App\Services\Calls\ZoomEventProcessor;
use App\Services\Calls\ZoomWebhookVerifier;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/zoom/webhook/{key}: Zoom Phone events for one workspace. The key in the address picks the workspace and that workspace's own
 * Secret Token must sign the request (Zoom's x-zm-signature scheme). Order matters: find the workspace, answer Zoom's one-time endpoint
 * validation, check the signature over the raw body, and only then read the event.
 */
class ZoomWebhookController extends Controller
{
    public function __invoke(Request $request, string $key, ZoomWebhookVerifier $verifier, ZoomEventProcessor $processor, CurrentWorkspace $current): JsonResponse
    {
        $workspaceId = ZoomConnection::workspaceIdForKey($key);
        $workspace = $workspaceId ? Workspace::find($workspaceId) : null;
        if (! $workspace || ! $workspace->isActive()) {
            return response()->json(['error' => 'unknown_endpoint'], 404);
        }

        return $current->runAs($workspace, fn () => $this->receive($request, $verifier, $processor));
    }

    private function receive(Request $request, ZoomWebhookVerifier $verifier, ZoomEventProcessor $processor): JsonResponse
    {
        $secret = ZoomConnection::secret();
        if ($secret === null) {
            return response()->json(['error' => 'unknown_endpoint'], 404);
        }

        $raw = $request->getContent();
        if (strlen($raw) > (int) config('routewise.max_body_bytes')) {
            return response()->json(['error' => 'payload_too_large'], 413);
        }
        $body = json_decode($raw, true);
        if (! is_array($body)) {
            return response()->json(['error' => 'invalid_json'], 400);
        }

        // Zoom's one-time validation of a new address. The reply is an HMAC of a value the caller chooses, so it is only given for the plain
        // random tokens Zoom sends: a value shaped like a signed string ("v0:time:body") must never be answered, or the reply would be a valid signature.
        if (($body['event'] ?? null) === 'endpoint.url_validation') {
            $plain = (string) data_get($body, 'payload.plainToken', '');

            return preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $plain) ? response()->json($verifier->challenge($secret, $plain)) : response()->json(['error' => 'invalid_token'], 400);
        }

        $check = $verifier->verify($secret, $request->header('x-zm-request-timestamp'), $request->header('x-zm-signature'), $raw);
        if ($check !== ZoomWebhookVerifier::OK) {
            return response()->json(['error' => 'invalid_signature', 'reason' => $check], 401);
        }

        $account = ZoomConnection::accountId();
        if ($account && data_get($body, 'payload.account_id') !== $account) {
            return response()->json(['error' => 'wrong_account'], 403);
        }

        return response()->json(['status' => $processor->handle($body)]);
    }
}
