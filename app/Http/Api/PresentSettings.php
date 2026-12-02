<?php

namespace App\Http\Api;

use App\Models\AuditLog;
use App\Models\ContactBlock;
use App\Models\Invitation;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Models\SavedReply;
use App\Models\ScoringRule;
use App\Models\WorkspaceUser;
use App\Services\Leads\SourceHealth;
use App\Support\Roles;

/** What the API shows of settings and team records. Only the listed fields leave the system; no secret is among them. */
final class PresentSettings
{
    /** The login link, WhatsApp number and CRM id are on the admins' edit page only, so only admins get them. */
    public static function owner(Owner $o, bool $admin): array
    {
        $out = [
            'id' => $o->id, 'name' => $o->name, 'email' => $o->email, 'active' => (bool) $o->active, 'away_until' => Present::time($o->away_until),
            'regions' => $o->regionList(), 'segments' => $o->segmentList(), 'capacity_per_day' => (int) $o->capacity_per_day, 'has_login' => $o->user_id !== null,
        ];

        return $admin ? $out + [
            'user_id' => $o->user_id, 'crm_owner_id' => $o->crm_owner_id, 'whatsapp_number' => $o->whatsapp_e164, 'whatsapp_allowed' => $o->canGetWhatsAppAlerts(),
        ] : $out;
    }

    public static function source(LeadSource $s): array
    {
        $health = app(SourceHealth::class)->status($s);

        return [
            'id' => $s->id, 'name' => $s->name, 'slug' => $s->slug, 'active' => (bool) $s->active, 'form_enabled' => (bool) $s->form_enabled,
            'endpoint' => url('/api/v1/webhooks/'.$s->slug), 'leads' => $s->leads()->count(),
            'health' => $health['state'], 'health_text' => $health['text'], 'last_used_at' => Present::time($s->last_used_at),
        ];
    }

    public static function scoringRule(ScoringRule $r): array
    {
        return ['id' => $r->id, 'key' => $r->key, 'label' => $r->label, 'description' => $r->description, 'points' => $r->points, 'active' => $r->active];
    }

    public static function savedReply(SavedReply $r): array
    {
        return ['id' => $r->id, 'title' => $r->title, 'channel' => $r->channel, 'subject' => $r->subject, 'body' => $r->body, 'created_by' => $r->created_by];
    }

    public static function contactBlock(ContactBlock $b): array
    {
        return ['id' => $b->id, 'kind' => $b->kind, 'value' => $b->value, 'reason' => $b->reason, 'added_by' => $b->created_by, 'created_at' => Present::time($b->created_at)];
    }

    public static function member(WorkspaceUser $m): array
    {
        return [
            'id' => $m->id, 'name' => $m->user?->name, 'email' => $m->user?->email, 'role' => $m->role, 'role_label' => $m->customRole?->name ?? Roles::label($m->role),
            'custom_role_id' => $m->custom_role_id, 'joined_at' => Present::time($m->created_at),
        ];
    }

    /** Never the link or its hash. */
    public static function invitation(Invitation $i): array
    {
        return [
            'id' => $i->id, 'email' => $i->email, 'role' => $i->role, 'status' => $i->statusLabel(), 'invited_by' => $i->inviter?->name,
            'expires_at' => Present::time($i->expires_at), 'created_at' => Present::time($i->created_at),
        ];
    }

    public static function auditEntry(AuditLog $e): array
    {
        return [
            'at' => Present::time($e->created_at), 'who' => $e->user?->name ?? 'System', 'action' => $e->action, 'label' => AuditLog::label($e->action),
            'detail' => (object) ($e->meta ?? []), 'ip' => $e->ip,
        ];
    }
}
