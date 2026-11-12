<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\WebhookDelivery;
use App\Services\Billing\Entitlements;
use App\Services\Crm\CrmSyncService;
use App\Support\CurrentWorkspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;

/**
 * The common last steps for a lead that an ad platform hands over (Google Ads, Facebook and Instagram): the guards a paying workspace needs
 * (running, not paused, not read-only, within its plan), the "email or phone" rule, one lead per platform lead id, then the normal pipeline.
 * Every call leaves one row in webhook_deliveries. Call it inside the workspace of the source.
 */
class ChannelIntake
{
    public const OK = 'accepted';

    public function __construct(private readonly LeadPipeline $pipeline, private readonly CrmSyncService $crm) {}

    /**
     * @param  array<string,mixed>  $payload  fields in the shape the pipeline understands, plus any attribution keys
     * @return array{status:string,http:int,lead:?Lead,error:?string} status is accepted, duplicate, invalid, paused, read_only or plan_limit
     */
    public function accept(LeadSource $src, array $payload, ?string $externalId, string $channel, string $rawBody, ?string $ip): array
    {
        $log = fn (string $outcome, int $http, ?Lead $lead = null, ?string $error = null) => WebhookDelivery::create([
            'lead_source_id' => $src->id, 'source_slug' => mb_substr($src->slug, 0, 80), 'ip' => $ip,
            'outcome' => $channel.'_'.$outcome, 'http_status' => $http, 'lead_id' => $lead?->id,
            'payload_sha256' => hash('sha256', $rawBody), 'payload_bytes' => strlen($rawBody), 'error' => $error,
        ]);
        $fail = function (string $status, int $http, string $error) use ($src, $log) {
            $src->forceFill(['last_failed_at' => now()])->save();
            $log($status, $http, null, $error);

            return ['status' => $status, 'http' => $http, 'lead' => null, 'error' => $error];
        };

        if (! $src->workspace->isActive() || ! $src->active) {
            return $fail('paused', 403, 'The source or the workspace is paused');
        }
        if (app(CurrentWorkspace::class)->get()?->isReadOnly()) {
            return $fail('read_only', 402, 'Trial or plan ended');
        }
        if (! app(Entitlements::class)->canAdd('leads_per_month')) {
            return $fail('plan_limit', 429, 'Monthly lead limit reached');
        }

        $validator = Validator::make($payload, [
            'email' => ['nullable', 'string', 'max:254', 'email:rfc'], 'phone' => ['nullable', 'string', 'max:40'],
            'first_name' => ['nullable', 'string', 'max:80'], 'last_name' => ['nullable', 'string', 'max:80'], 'name' => ['nullable', 'string', 'max:160'],
            'company' => ['nullable', 'string', 'max:160'], 'job_title' => ['nullable', 'string', 'max:160'], 'country' => ['nullable', 'string', 'max:60'],
            'message' => ['nullable', 'string', 'max:5000'],
        ]);
        $validator->after(function ($v) use ($payload) {
            if (blank($payload['email'] ?? null) && blank($payload['phone'] ?? null)) {
                $v->errors()->add('email', 'The lead has no email address and no phone number.');
            }
        });
        if ($validator->fails()) {
            return $fail('invalid', 422, collect($validator->errors()->all())->implode(' '));
        }

        if ($externalId && ($existing = Lead::where('lead_source_id', $src->id)->where('external_id', $externalId)->first())) {
            $log('duplicate', 200, $existing);

            return ['status' => 'duplicate', 'http' => 200, 'lead' => $existing, 'error' => null];
        }

        try {
            $lead = $this->pipeline->ingest($src, $payload, $externalId);
        } catch (UniqueConstraintViolationException) {
            $existing = Lead::where('lead_source_id', $src->id)->where('external_id', $externalId)->first();
            $log('duplicate', 200, $existing);

            return ['status' => 'duplicate', 'http' => 200, 'lead' => $existing, 'error' => null];
        }
        if ($lead->status === Lead::STATUS_ROUTED) {
            $lead = $this->crm->sync($lead);
        }
        $src->forceFill(['last_used_at' => now()])->save();
        $log('accepted', 201, $lead);

        return ['status' => self::OK, 'http' => 201, 'lead' => $lead, 'error' => null];
    }
}
