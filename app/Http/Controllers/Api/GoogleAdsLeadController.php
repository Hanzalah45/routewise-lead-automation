<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LeadSource;
use App\Models\WebhookDelivery;
use App\Services\Leads\ChannelIntake;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Google Ads lead form extensions: POST /api/v1/google-ads/{slug}.
 * Google sends JSON (lead_id, user_column_data, form_id, campaign_id, gcl_id, google_key, is_test). The google_key must match this source's key.
 * Google retries on any answer other than 200, so a lead that can never be accepted (no email and no phone) is answered 200 and logged.
 * Built from Google's webhook documentation and tested with fake payloads; not run against a live Google Ads account.
 */
class GoogleAdsLeadController extends Controller
{
    /** Google's column ids and where they go. Anything else becomes a line in the message so no answer is lost. */
    private const COLUMNS = [
        'FULL_NAME' => 'name', 'FIRST_NAME' => 'first_name', 'LAST_NAME' => 'last_name', 'EMAIL' => 'email', 'PHONE_NUMBER' => 'phone',
        'COMPANY_NAME' => 'company', 'JOB_TITLE' => 'job_title', 'COUNTRY' => 'country',
    ];

    public function __invoke(Request $request, string $slug, ChannelIntake $intake): JsonResponse
    {
        $src = LeadSource::withoutGlobalScope('workspace')->with('workspace')->where('slug', $slug)->first();
        if (! $src || ! $src->workspace || ! $src->isWebhook()) {
            return response()->json(['error' => 'unknown_source'], 404);
        }

        return app(CurrentWorkspace::class)->runAs($src->workspace, fn () => $this->receive($request, $src, $intake));
    }

    private function receive(Request $request, LeadSource $src, ChannelIntake $intake): JsonResponse
    {
        $body = $request->getContent();
        $data = json_decode($body, true);
        if (! is_array($data) || array_is_list($data) || strlen($body) > (int) config('routewise.max_body_bytes')) {
            return response()->json(['error' => 'invalid_body'], 400);
        }
        if (! hash_equals($src->googleKey(), (string) ($data['google_key'] ?? ''))) {
            WebhookDelivery::create(['lead_source_id' => $src->id, 'source_slug' => $src->slug, 'ip' => $request->ip(), 'outcome' => 'google_wrong_key', 'http_status' => 401, 'payload_sha256' => hash('sha256', $body), 'payload_bytes' => strlen($body), 'error' => 'The key did not match']);
            // Not marked as a broken source on purpose: anyone could send a wrong key. It shows as a quiet notice on the Lead sources page.
            return response()->json(['error' => 'wrong_key'], 401);
        }

        $payload = ['consent' => true];   // the person filled in Google's own form and its privacy text
        $extra = [];
        foreach ((array) ($data['user_column_data'] ?? []) as $col) {
            if (! is_array($col) || ! is_scalar($col['column_id'] ?? null) || ! is_scalar($col['string_value'] ?? null)) {
                continue;   // anything that is not plain text is ignored, never guessed at
            }
            $id = strtoupper((string) $col['column_id']);
            $value = trim((string) $col['string_value']);
            if ($value === '') {
                continue;
            }
            if (isset(self::COLUMNS[$id])) {
                $payload[self::COLUMNS[$id]] ??= $value;
            } else {
                $label = is_scalar($col['column_name'] ?? null) && trim((string) $col['column_name']) !== '' ? trim((string) $col['column_name']) : ucwords(strtolower(str_replace('_', ' ', $id)));
                $extra[] = mb_substr($label, 0, 80).': '.$value;
            }
        }
        if ($extra) {
            $payload['message'] = mb_substr(implode("\n", $extra), 0, 5000);
        }
        $payload += [
            'utm_source' => 'google', 'utm_medium' => 'lead_form',
            'gclid' => $data['gcl_id'] ?? null, 'campaign_id' => $data['campaign_id'] ?? null, 'form_id' => $data['form_id'] ?? null, 'ad_id' => $data['creative_id'] ?? ($data['adgroup_id'] ?? null),
        ];

        $leadId = isset($data['lead_id']) && is_scalar($data['lead_id']) ? mb_substr((string) $data['lead_id'], 0, 120) : null;
        $r = $intake->accept($src, $payload, $leadId, 'google', $body, $request->ip());

        if ($r['status'] === 'invalid') {
            return response()->json(['ok' => false, 'ignored' => $r['error']]);   // 200 on purpose: it would never be acceptable, so Google must not retry it
        }

        return response()->json(['ok' => in_array($r['status'], [ChannelIntake::OK, 'duplicate'], true)] + ($r['lead'] ? ['id' => $r['lead']->uuid] : []), $r['http'] === 201 ? 200 : $r['http']);
    }
}
