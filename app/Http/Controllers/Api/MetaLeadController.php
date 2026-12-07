<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\UsesMetaApp;
use App\Http\Controllers\Controller;
use App\Jobs\FetchMetaLead;
use App\Models\LeadSource;
use App\Services\Leads\Meta\MetaGraphException;
use App\Services\Leads\Meta\MetaLeadProcessor;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Facebook and Instagram Lead Ads (one Meta app serves every customer).
 *  GET  /api/v1/meta/leads   Meta's one-time check (hub.challenge) against ROUTEWISE_META_VERIFY_TOKEN.
 *  POST /api/v1/meta/leads   "a new lead" notices, signed with X-Hub-Signature-256 (HMAC-SHA256 of the raw body with the app secret).
 * The Page id in a notice says whose lead it is; a notice for a Page nobody connected is dropped. Meta only sends the lead's id, so the
 * answers are fetched with the Page token the owner saved. Always answered 200 once the signature is right, so Meta does not retry what we
 * already handle ourselves. Off (404) until the app secret and verify token are set.
 * Built from Meta's public documentation and tested with signed fake notices; not run against a live Meta account.
 */
class MetaLeadController extends Controller
{
    use UsesMetaApp;

    public function verify(Request $request, ?string $key = null): Response
    {
        $token = $this->metaApp($key, (string) config('routewise.meta.app_secret'), (string) config('routewise.meta.verify_token'))['verify'];
        abort_if($token === '', 404);

        if ($request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        abort(403);
    }

    public function receive(Request $request, MetaLeadProcessor $processor, ?string $key = null): JsonResponse
    {
        ['secret' => $secret, 'only' => $only] = $this->metaApp($key, (string) config('routewise.meta.app_secret'), (string) config('routewise.meta.verify_token'));
        abort_if($secret === '', 404);

        $body = $request->getContent();
        if (! hash_equals('sha256='.hash_hmac('sha256', $body, $secret), (string) $request->header('X-Hub-Signature-256'))) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        $handled = 0;
        foreach ((array) (json_decode($body, true)['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? null) !== 'leadgen' || ! is_array($change['value'] ?? null)) {
                    continue;
                }
                $event = $change['value'] + ['page_id' => $entry['id'] ?? null];
                $pageId = (string) ($event['page_id'] ?? '');
                $src = $pageId === '' ? null : LeadSource::withoutGlobalScope('workspace')->with('workspace')->where('meta_page_id', $pageId)->first();
                if (! $src || ! $src->workspace || ($only !== null && $src->workspace_id !== $only)) {
                    continue;
                }

                app(CurrentWorkspace::class)->runAs($src->workspace, function () use ($processor, $src, $event, $body, $request, &$handled) {
                    try {
                        $processor->handle($src, $event, $body, $request->ip());
                    } catch (MetaGraphException) {
                        FetchMetaLead::dispatch($src->id, $event, $body)->delay(now()->addMinute());   // Meta was busy: try again later
                    }
                    $handled++;
                });
            }
        }

        return response()->json(['ok' => true, 'handled' => $handled]);
    }
}
