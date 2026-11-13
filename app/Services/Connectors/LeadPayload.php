<?php

namespace App\Services\Connectors;

use App\Models\Lead;

/** What a connector may send about a lead: the enquiry itself and where it stands, never private notes, calls, other customers or internal ids. */
class LeadPayload
{
    /** @return array<string,mixed> */
    public static function for(Lead $lead): array
    {
        $lead->loadMissing(['source', 'owner', 'tags']);

        return [
            'id' => $lead->uuid,
            'received_at' => $lead->received_at?->utc()->toIso8601String(),
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
            'name' => $lead->fullName(),
            'email' => $lead->email,
            'phone' => $lead->phone_e164 ?: $lead->phone,
            'company' => $lead->company,
            'job_title' => $lead->job_title,
            'country' => $lead->country,
            'message' => $lead->message,
            'source' => $lead->source && ! $lead->source->isWebhook() ? $lead->source->kind : $lead->source?->name,
            'score' => $lead->score,
            'tier' => $lead->tier,
            'owner' => $lead->owner?->name,
            'tags' => $lead->tags->pluck('name')->all(),
            'custom' => (object) \App\Models\CustomField::orderBy('position')->orderBy('id')->get()
                ->mapWithKeys(fn ($f) => [$f->name => $f->show(($lead->custom ?? [])[(string) $f->id] ?? null)])->filter(fn ($v) => filled($v))->all(),
            'routewise_url' => route('leads.show', $lead->uuid),
        ];
    }

    /** A short readable summary used as a note in HubSpot and Pipedrive. */
    public static function note(Lead $lead): string
    {
        $p = self::for($lead);
        $lines = ['New enquiry from Routewise'];
        foreach (['source' => 'Source', 'tier' => 'Temperature', 'score' => 'Score', 'owner' => 'Owner in Routewise'] as $k => $label) {
            if (filled($p[$k] ?? null)) {
                $lines[] = "{$label}: {$p[$k]}";
            }
        }
        if (filled($p['message'])) {
            $lines[] = 'Message: '.mb_substr((string) $p['message'], 0, 1500);
        }
        $lines[] = 'Open in Routewise: '.$p['routewise_url'];

        return implode("\n", $lines);
    }
}
