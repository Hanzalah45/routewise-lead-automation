<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\WebhookDelivery;
use App\Services\Billing\Entitlements;
use App\Services\Crm\CrmSyncService;
use App\Services\Leads\LeadPipeline;
use App\Services\Webhooks\SignatureVerifier;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * POST /api/v1/webhooks/{source}
 * Order matters: find the source, check size, verify the signature over the RAW body, only then parse and validate.
 * Every request, accepted or not, leaves a row in webhook_deliveries (no payload content is stored there).
 */
class WebhookController extends Controller
{
    public function __invoke(Request $request, string $source, SignatureVerifier $signatures, LeadPipeline $pipeline, CrmSyncService $crm): JsonResponse
    {
        // The source's slug is all a sender knows, and it decides the workspace. Look it up across workspaces, then do
        // everything else as that workspace so every query below is scoped to it.
        $src = LeadSource::withoutGlobalScope('workspace')->with('workspace')->where('slug', $source)->first();
        if (! $src || ! $src->workspace) {
            // No workspace to file this under: record it as platform-level telemetry that no customer can see.
            $body = $request->getContent();
            DB::table('webhook_deliveries')->insert([
                'workspace_id' => null, 'lead_source_id' => null, 'source_slug' => mb_substr($source, 0, 80), 'ip' => $request->ip(),
                'outcome' => 'unknown_source', 'http_status' => 404, 'payload_sha256' => hash('sha256', $body), 'payload_bytes' => strlen($body), 'created_at' => now(),
            ]);

            return response()->json(['error' => 'unknown_source'], 404);
        }

        return app(CurrentWorkspace::class)->runAs($src->workspace, fn () => $this->receive($request, $source, $src, $signatures, $pipeline, $crm));
    }

    private function receive(Request $request, string $source, LeadSource $src, SignatureVerifier $signatures, LeadPipeline $pipeline, CrmSyncService $crm): JsonResponse
    {
        $body = $request->getContent();
        $log = fn (string $outcome, int $status, ?LeadSource $src = null, ?Lead $lead = null, ?string $error = null) => WebhookDelivery::create([
            'lead_source_id' => $src?->id, 'source_slug' => mb_substr($source, 0, 80), 'ip' => $request->ip(),
            'outcome' => $outcome, 'http_status' => $status, 'lead_id' => $lead?->id,
            'payload_sha256' => hash('sha256', $body), 'payload_bytes' => strlen($body), 'error' => $error,
        ]);

        if (! $src->workspace->isActive()) {
            $log('workspace_suspended', 403, $src);

            return response()->json(['error' => 'workspace_suspended'], 403);
        }
        if (! $src->active) {
            $log('inactive_source', 403, $src);

            return response()->json(['error' => 'source_disabled'], 403);
        }
        if (strlen($body) > (int) config('routewise.max_body_bytes')) {
            $log('too_large', 413, $src);

            return response()->json(['error' => 'payload_too_large'], 413);
        }

        $check = $signatures->verify($src->secret(), $body, $request->header('X-Routewise-Signature'));
        if ($check !== SignatureVerifier::OK) {
            $outcome = $check === SignatureVerifier::EXPIRED ? 'expired' : 'invalid_signature';
            $log($outcome, 401, $src, null, $check);

            return response()->json(['error' => $outcome, 'reason' => $check], 401);
        }
        $src->forceFill(['last_used_at' => now()])->save();

        // After the free trial the workspace is read-only: new leads are refused (and the sender is told), not quietly stored and worked for free.
        if (app(\App\Support\CurrentWorkspace::class)->get()?->isReadOnly()) {
            $log('trial_ended', 402, $src, null, 'workspace is read-only');

            return response()->json(['error' => 'workspace_read_only', 'message' => 'This workspace\'s free trial or plan has ended, so it is not accepting new leads. Choose a plan to continue.'], 402);
        }

        if (! app(Entitlements::class)->canAdd('leads_per_month')) {
            $log('plan_limit', 429, $src, null, 'monthly lead limit reached');

            return response()->json(['error' => 'plan_limit_reached', 'message' => 'The monthly lead limit of this workspace\'s plan is reached. The lead was not stored; send it again after the plan changes.'], 429);
        }

        $payload = json_decode($body, true);
        if (! is_array($payload) || array_is_list($payload)) {
            $log('validation_failed', 422, $src, null, 'Body is not a JSON object');

            return response()->json(['error' => 'invalid_json', 'message' => 'The body must be a JSON object.'], 422);
        }

        $validator = Validator::make($payload, [
            'email' => ['nullable', 'string', 'max:254', 'email:rfc'],
            'phone' => ['nullable', 'string', 'max:40'],
            'first_name' => ['nullable', 'string', 'max:80'], 'last_name' => ['nullable', 'string', 'max:80'],
            'name' => ['nullable', 'string', 'max:160'], 'company' => ['nullable', 'string', 'max:160'],
            'job_title' => ['nullable', 'string', 'max:160'], 'country' => ['nullable', 'string', 'max:60'],
            'message' => ['nullable', 'string', 'max:5000'], 'external_id' => ['nullable', 'string', 'max:120'],
        ]);
        $validator->after(function ($v) use ($payload) {
            if (blank($payload['email'] ?? null) && blank($payload['phone'] ?? null)) {
                $v->errors()->add('email', 'Send at least an email or a phone number.');
            }
        });
        if ($validator->fails()) {
            $log('validation_failed', 422, $src, null, collect($validator->errors()->keys())->implode(', '));

            return response()->json(['error' => 'validation_failed', 'message' => 'The payload failed validation.', 'errors' => $validator->errors()], 422);
        }

        $externalId = $payload['external_id'] ?? $request->header('Idempotency-Key');
        $externalId = is_string($externalId) && $externalId !== '' ? mb_substr($externalId, 0, 120) : null;

        if ($externalId && ($existing = Lead::where('lead_source_id', $src->id)->where('external_id', $externalId)->first())) {
            $log('duplicate_delivery', 200, $src, $existing);

            return response()->json($this->present($existing, true), 200);
        }

        try {
            $lead = $pipeline->ingest($src, $payload, $externalId);
        } catch (UniqueConstraintViolationException) {
            $existing = Lead::where('lead_source_id', $src->id)->where('external_id', $externalId)->firstOrFail();
            $log('duplicate_delivery', 200, $src, $existing);

            return response()->json($this->present($existing, true), 200);
        }

        if ($lead->status === Lead::STATUS_ROUTED) {
            $lead = $crm->sync($lead);
        }

        $log('accepted', 201, $src, $lead);

        return response()->json($this->present($lead, false), 201);
    }

    /** @return array<string,mixed> */
    private function present(Lead $lead, bool $replay): array
    {
        $lead->loadMissing('owner');

        return [
            'id' => $lead->uuid,
            'replay' => $replay,
            'status' => $lead->status,
            'tier' => $lead->tier,
            'score' => $lead->score,
            'owner' => $lead->owner ? ['name' => $lead->owner->name, 'email' => $lead->owner->email] : null,
            'crm' => ['contact_id' => $lead->crm_contact_id, 'deal_id' => $lead->crm_deal_id, 'next_retry_at' => $lead->next_retry_at?->toIso8601String()],
        ];
    }
}
