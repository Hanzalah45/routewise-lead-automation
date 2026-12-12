<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\UsesMetaApp;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Setting;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Services\Messaging\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * WhatsApp Business Cloud API webhook.
 *  GET  /api/v1/whatsapp/webhook   Meta's one-time verification (hub.challenge), checked against HIZFLOW_WHATSAPP_VERIFY_TOKEN.
 *  POST /api/v1/whatsapp/webhook   Incoming messages and delivery receipts, verified with X-Hub-Signature-256 (HMAC-SHA256
 *                                  of the raw body with the app secret). Off (404) until the app secret is configured.
 *                                  Each event is filed under the workspace that connected the phone number id in its metadata.
 * Built from Meta's public documentation and tested with signed fake payloads; not run against a live WhatsApp account.
 */
class WhatsAppWebhookController extends Controller
{
    use UsesMetaApp;

    public function verify(Request $request, ?string $key = null): Response
    {
        $cfg = config('hizflow.messaging.whatsapp');
        $token = $this->metaApp($key, (string) $cfg['app_secret'], (string) $cfg['verify_token'])['verify'];
        if ($token === '') {
            abort(404);
        }

        if ($request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        abort(403);
    }

    public function receive(Request $request, ConversationService $conversations, ?string $key = null): JsonResponse
    {
        $cfg = config('hizflow.messaging.whatsapp');
        ['secret' => $secret, 'only' => $only] = $this->metaApp($key, (string) $cfg['app_secret'], (string) $cfg['verify_token']);
        if ($secret === '') {
            abort(404);
        }

        $body = $request->getContent();
        $expected = 'sha256='.hash_hmac('sha256', $body, (string) $secret);
        if (! hash_equals($expected, (string) $request->header('X-Hub-Signature-256'))) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        $stored = 0;
        foreach ((array) (json_decode($body, true)['entry'] ?? []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];

                // One Meta app serves every customer: the phone number id in the event says whose message it is. An event for a
                // number no workspace has connected is dropped, never guessed at.
                $workspace = $this->workspaceFor((string) ($value['metadata']['phone_number_id'] ?? ''));
                if (! $workspace || ($only !== null && $workspace->id !== $only)) {
                    continue;
                }

                $stored += app(CurrentWorkspace::class)->runAs($workspace, function () use ($value, $conversations) {
                    $count = 0;
                    foreach ($value['messages'] ?? [] as $incoming) {
                        $count += $this->storeIncoming($incoming, $conversations) ? 1 : 0;
                    }
                    foreach ($value['statuses'] ?? [] as $status) {
                        $this->applyStatus($status);
                    }

                    return $count;
                });
            }
        }

        return response()->json(['ok' => true, 'stored' => $stored]);
    }

    private function workspaceFor(string $phoneNumberId): ?Workspace
    {
        if ($phoneNumberId === '') {
            return null;
        }
        $id = Setting::withoutGlobalScope('workspace')->where('key', 'whatsapp.phone_number_id')->where('value', $phoneNumberId)->value('workspace_id');

        return $id ? Workspace::where('id', $id)->where('status', 'active')->first() : null;
    }

    private function storeIncoming(array $incoming, ConversationService $conversations): bool
    {
        $id = $incoming['id'] ?? null;
        $from = preg_replace('/\D/', '', (string) ($incoming['from'] ?? ''));
        $text = $incoming['text']['body'] ?? null;
        if ($from === '' || ! is_string($text) || $text === '') {
            return false;   // only plain text is handled
        }
        if ($id && Message::where('external_id', $id)->exists()) {
            return false;   // Meta redelivers; each message is stored once
        }

        // A team member who wrote STOP to the alerts: from now on no WhatsApp alert is sent to them. It is not a lead's message.
        if (in_array(mb_strtolower(trim($text, " \t\n\r.!")), ['stop', 'stop all', 'unsubscribe'], true)) {
            $member = \App\Models\Owner::where('whatsapp_e164', '+'.$from)->first();
            if ($member) {
                if ($member->whatsapp_opted_out_at === null) {
                    $member->update(['whatsapp_opted_out_at' => now()]);
                    \App\Models\AuditLog::record('owner.whatsapp_stop', null, $member, ['owner' => $member->name]);
                }

                return false;
            }
        }

        $lead = Lead::where('phone_e164', '+'.$from)->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE])->latest('id')->first();
        if (! $lead) {
            // No lead has this number: a person decides, so the message is parked in the inbox instead of being lost.
            app(\App\Services\Messaging\InboundMessages::class)->park('whatsapp', '+'.$from, null, $text, $id, 'none');

            return false;
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(fn () => $conversations->recordInbound($lead, $text, $id));
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return false;   // the same delivery reached us twice at once and the other copy won: it is stored once
        }

        return true;
    }

    private function applyStatus(array $status): void
    {
        $progress = ['sent' => 1, 'delivered' => 2, 'read' => 3];
        $new = $status['status'] ?? '';
        if (! in_array($new, ['sent', 'delivered', 'read', 'failed'], true) || empty($status['id'])) {
            return;
        }
        // Receipts can arrive in any order and more than once: a status only ever moves forward, and a late failure never undoes a message
        // that was already delivered or read.
        foreach (Message::where('external_id', $status['id'])->where('direction', 'out')->get() as $message) {
            $current = (string) $message->status;
            $moves = $new === 'failed'
                ? ! in_array($current, ['delivered', 'read'], true)
                : ($progress[$new] > ($progress[$current] ?? 0));
            if ($moves && $current !== $new) {
                $message->update(['status' => $new]);
            }
        }
    }
}
