<?php

namespace App\Http\Api;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadEvent;
use App\Models\Meeting;
use App\Models\Message;

/** What the API shows of each record. Only the listed fields ever leave the system. */
final class Present
{
    public static function time(mixed $t): ?string
    {
        return $t ? \Illuminate\Support\Carbon::parse($t)->toIso8601ZuluString() : null;
    }

    public static function lead(Lead $l): array
    {
        return [
            'id' => $l->uuid,
            'first_name' => $l->first_name, 'last_name' => $l->last_name, 'name' => $l->fullName(),
            'email' => $l->email, 'phone' => $l->phone, 'company' => $l->company, 'job_title' => $l->job_title, 'country' => $l->country,
            'message' => $l->message,
            'status' => $l->status, 'score' => $l->score, 'tier' => $l->tier, 'temperature' => $l->temperature,
            'source' => $l->source ? ['id' => $l->source->id, 'name' => $l->source->name] : null,
            'owner' => $l->owner ? ['id' => $l->owner->id, 'name' => $l->owner->name] : null,
            'tags' => $l->relationLoaded('tags') ? $l->tags->pluck('name')->values()->all() : [],
            'sla_status' => $l->sla_status, 'fast_track' => (bool) $l->fast_track,
            'received_at' => self::time($l->received_at), 'first_response_due_at' => self::time($l->first_response_due_at), 'first_response_at' => self::time($l->first_response_at),
            'closed_at' => self::time($l->closed_at), 'closed_reason' => $l->closed_reason,
        ];
    }

    public static function event(LeadEvent $e): array
    {
        return ['type' => $e->type, 'message' => (string) $e->message, 'at' => self::time($e->created_at)];
    }

    public static function followUp(FollowUp $f): array
    {
        return [
            'id' => $f->uuid, 'lead_id' => $f->lead?->uuid, 'kind' => $f->kind, 'status' => $f->status, 'note' => $f->note, 'outcome' => $f->outcome,
            'due_at' => self::time($f->due_at), 'completed_at' => self::time($f->completed_at),
        ];
    }

    public static function meeting(Meeting $m): array
    {
        return [
            'id' => $m->uuid, 'lead_id' => $m->lead?->uuid, 'title' => $m->title, 'status' => $m->status, 'location' => $m->location,
            'starts_at' => self::time($m->starts_at), 'ends_at' => self::time($m->ends_at),
        ];
    }

    public static function message(Message $m): array
    {
        return ['id' => $m->id, 'channel' => $m->channel, 'direction' => $m->direction, 'status' => $m->status, 'subject' => $m->subject, 'body' => $m->body, 'at' => self::time($m->created_at)];
    }
}
