<?php

namespace App\Http\Api;

use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\CallRecord;
use App\Models\CustomField;
use App\Models\CustomRole;
use App\Models\LeadAttachment;
use App\Models\Mention;
use App\Models\Message;
use App\Models\Tag;
use App\Models\Team;

/** What the API shows of automations, tags, fields, teams, calls, roles and the rest. Only the listed fields ever leave the system. */
final class PresentExtras
{
    public static function automation(Automation $a): array
    {
        return [
            'id' => $a->id, 'name' => $a->name, 'trigger' => $a->trigger, 'enabled' => (bool) $a->enabled,
            'conditions' => $a->conditions ?? [], 'actions' => $a->actions ?? [], 'summary' => $a->summary(),
            'created_at' => Present::time($a->created_at), 'updated_at' => Present::time($a->updated_at),
        ];
    }

    public static function run(AutomationRun $r): array
    {
        return [
            'id' => $r->id, 'automation_id' => $r->automation_id, 'automation' => $r->automation?->name,
            'subject' => $r->subject, 'status' => $r->status, 'message' => $r->message, 'at' => Present::time($r->created_at),
        ];
    }

    /** Needs the four counts loaded. */
    public static function tag(Tag $t): array
    {
        return [
            'id' => $t->id, 'name' => $t->name,
            'leads' => (int) $t->leads_count, 'contacts' => (int) $t->contacts_count, 'companies' => (int) $t->companies_count, 'deals' => (int) $t->deals_count,
        ];
    }

    public static function customField(CustomField $f): array
    {
        return ['id' => $f->id, 'name' => $f->name, 'kind' => $f->kind, 'options' => array_values((array) $f->options), 'position' => (int) $f->position];
    }

    public static function team(Team $t): array
    {
        return ['id' => $t->uuid, 'name' => $t->name, 'owners' => $t->owners->map(fn ($o) => ['id' => $o->id, 'name' => $o->name])->values()->all()];
    }

    public static function call(CallRecord $c): array
    {
        return [
            'id' => $c->uuid, 'lead_id' => $c->lead?->uuid, 'lead_name' => $c->lead?->fullName(),
            'direction' => $c->direction, 'status' => $c->status, 'from_number' => $c->from_number, 'to_number' => $c->to_number,
            'started_at' => Present::time($c->started_at), 'answered_at' => Present::time($c->answered_at), 'ended_at' => Present::time($c->ended_at), 'talk_seconds' => $c->talk_seconds,
            'outcome' => $c->outcome, 'outcome_note' => $c->outcome_note, 'outcome_at' => Present::time($c->outcome_at),
            'review_status' => $c->review_status, 'has_recording' => (bool) $c->has_recording,
        ];
    }

    /** The newest message of a conversation. */
    public static function thread(Message $m): array
    {
        $lead = $m->lead;

        return [
            'lead_id' => $lead->uuid, 'lead_name' => $lead->fullName(),
            'owner' => $lead->owner ? ['id' => $lead->owner->id, 'name' => $lead->owner->name] : null,
            'last_message' => Present::message($m),
        ];
    }

    /** @param  array<string,array{0:int,1:\Illuminate\Support\Collection}>  $results  as the search screen builds them */
    public static function search(string $q, array $results): array
    {
        $shape = [
            'leads' => [Present::class, 'lead'],
            'contacts' => fn ($c) => ['id' => $c->uuid, 'name' => $c->fullName(), 'email' => $c->email, 'job_title' => $c->job_title],
            'companies' => fn ($c) => ['id' => $c->uuid, 'name' => $c->name, 'domain' => $c->domain],
            'deals' => fn ($d) => ['id' => $d->uuid, 'name' => $d->name, 'status' => $d->status, 'amount' => PresentCrm::amount($d->amount_cents), 'currency' => $d->currency],
            'tags' => fn ($t) => ['id' => $t->id, 'name' => $t->name, 'leads' => (int) $t->leads_count],
        ];
        $out = ['query' => $q, 'totals' => []];
        foreach ($shape as $kind => $map) {
            [$total, $items] = $results[$kind] ?? [0, collect()];
            $out['totals'][$kind] = $total;
            $out[$kind] = $items->map(fn ($item) => $map($item))->values()->all();
        }

        return $out;
    }

    public static function mention(Mention $m): array
    {
        return [
            'id' => $m->id, 'lead_id' => $m->lead?->uuid, 'lead_name' => $m->lead?->fullName(), 'from' => $m->by_name, 'excerpt' => $m->excerpt,
            'at' => Present::time($m->created_at), 'read_at' => Present::time($m->read_at),
        ];
    }

    public static function role(CustomRole $r): array
    {
        return [
            'id' => $r->id, 'name' => $r->name, 'base_role' => $r->base_role, 'scope' => $r->scope,
            'can_export' => (bool) $r->can_export, 'can_review' => (bool) $r->can_review, 'can_delete' => (bool) $r->can_delete, 'can_reassign' => (bool) $r->can_reassign,
            'people' => $r->memberships()->where('status', 'active')->count(),
        ];
    }

    /** Never the stored path. */
    public static function attachment(LeadAttachment $a): array
    {
        return ['id' => $a->uuid, 'name' => $a->name, 'size' => (int) $a->size, 'uploaded_by' => $a->uploaded_by, 'created_at' => Present::time($a->created_at)];
    }
}
