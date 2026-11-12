<?php

namespace App\Services\Leads\Meta;

use App\Models\LeadSource;
use App\Models\WebhookDelivery;
use App\Services\Leads\ChannelIntake;

/** One new Facebook or Instagram lead: fetch its answers with the Page's token, turn them into a lead. Run inside the source's workspace. */
class MetaLeadProcessor
{
    /** Meta's form field names and where they go. Anything else becomes a line in the message so no answer is lost. */
    private const FIELDS = [
        'full_name' => 'name', 'first_name' => 'first_name', 'last_name' => 'last_name', 'email' => 'email', 'phone_number' => 'phone',
        'work_email' => 'email', 'work_phone_number' => 'phone', 'company_name' => 'company', 'job_title' => 'job_title', 'country' => 'country',
    ];

    public function __construct(private readonly MetaGraph $graph, private readonly ChannelIntake $intake) {}

    /**
     * @param  array<string,mixed>  $event  the leadgen change from Meta's webhook (leadgen_id, page_id, form_id, ad_id ...)
     * @return string accepted, duplicate, invalid, paused, read_only, plan_limit, needs_connection, or retry (try again later)
     *
     * @throws MetaGraphException when it should be tried again and the caller can retry
     */
    public function handle(LeadSource $src, array $event, string $rawBody, ?string $ip): string
    {
        $leadgenId = (string) ($event['leadgen_id'] ?? '');
        $token = $src->metaToken();
        $log = fn (string $outcome, int $http, ?string $error) => WebhookDelivery::create([
            'lead_source_id' => $src->id, 'source_slug' => $src->slug, 'ip' => $ip, 'outcome' => 'meta_'.$outcome, 'http_status' => $http,
            'payload_sha256' => hash('sha256', $rawBody), 'payload_bytes' => strlen($rawBody), 'error' => $error,
        ]);

        if ($leadgenId === '' || ! $token) {
            $src->forceFill(['last_failed_at' => now()])->save();
            $log('needs_connection', 400, $token ? 'Meta sent no lead id' : 'No access token is saved for this Page');

            return 'needs_connection';
        }

        try {
            $lead = $this->graph->lead($leadgenId, $token);
        } catch (MetaGraphException $e) {
            if ($e->transient) {
                $log('retry', 503, $e->getMessage());

                throw $e;
            }
            $src->forceFill(['last_failed_at' => now()])->save();
            $log('fetch_failed', 502, $e->getMessage());

            return 'needs_connection';
        }

        $payload = ['consent' => true];   // the person filled in Meta's own form and its privacy text
        $extra = [];
        foreach ($lead['field_data'] as $field) {
            if (! is_array($field) || ! is_scalar($field['name'] ?? null)) {
                continue;   // anything that is not plain text is ignored, never guessed at
            }
            $name = strtolower((string) $field['name']);
            $value = trim(implode(', ', array_map('strval', array_filter((array) ($field['values'] ?? []), 'is_scalar'))));
            if ($name === '' || $value === '') {
                continue;
            }
            if (isset(self::FIELDS[$name])) {
                $payload[self::FIELDS[$name]] ??= $value;
            } else {
                $extra[] = ucwords(str_replace('_', ' ', $name)).': '.$value;
            }
        }
        if ($extra) {
            $payload['message'] = mb_substr(implode("\n", $extra), 0, 5000);
        }
        $payload += [
            'utm_source' => 'facebook', 'utm_medium' => 'lead_form',
            'campaign_id' => $lead['campaign_id'] ?? null, 'ad_id' => $lead['ad_id'] ?? ($event['ad_id'] ?? null), 'form_id' => $lead['form_id'] ?? ($event['form_id'] ?? null),
        ];

        return $this->intake->accept($src, $payload, 'meta-'.$leadgenId, 'meta', $rawBody, $ip)['status'];
    }
}
