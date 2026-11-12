<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\Email\InboundEmailConnection;
use App\Services\Messaging\InboundMessages;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/email/inbound/{key}: a customer's email, forwarded as JSON by a mail service or an automation tool.
 *   header  X-Routewise-Signature: sha256=<hex HMAC-SHA256 of the raw body with the workspace's inbound secret>
 *   body    {"from": "Name <a@b.example>", "subject": "...", "text": "...", "message_id": "<id@host>"}   ("html" is accepted when there is no "text")
 *           Add "to" and "cc" (a string or a list) when the mail was copied (BCC) from a team member's own mailbox: when "from" is a team
 *           member or lead owner of the workspace, the mail is logged as an email TO each recipient who is exactly one open lead.
 * An unknown key is 404; a bad or missing signature is 401 and stores nothing. This is a Routewise format, not a provider's: it has never
 * received mail from a live mail service, only the tests and a local script.
 */
class InboundEmailController extends Controller
{
    public const MAX_BYTES = 262144;

    public function receive(Request $request, string $key, InboundMessages $inbound): JsonResponse
    {
        $workspaceId = preg_match('/^[a-z0-9]{20,64}$/', $key) ? InboundEmailConnection::workspaceIdForKey($key) : null;
        $workspace = $workspaceId ? Workspace::where('id', $workspaceId)->where('status', 'active')->first() : null;
        abort_unless($workspace, 404);

        $raw = $request->getContent();
        if (strlen($raw) > self::MAX_BYTES) {
            return response()->json(['error' => 'too_large'], 413);
        }

        return app(CurrentWorkspace::class)->runAs($workspace, function () use ($request, $raw, $inbound) {
            $secret = InboundEmailConnection::secret();
            $given = (string) $request->header('X-Routewise-Signature');
            if ($secret === null || ! hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $given)) {
                return response()->json(['error' => 'invalid_signature'], 401);
            }
            $data = json_decode($raw, true);
            if (! is_array($data)) {
                return response()->json(['error' => 'invalid_json'], 422);
            }

            return response()->json(['status' => $inbound->email($data)]);
        });
    }
}
