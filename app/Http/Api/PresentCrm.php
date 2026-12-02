<?php

namespace App\Http\Api;

use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Deal;
use App\Models\DealAmountChange;
use App\Models\Owner;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\TrashItem;
use Illuminate\Support\Collection;

/** What the API shows of CRM records. Only the listed fields ever leave the system. */
final class PresentCrm
{
    public static function contact(Contact $c): array
    {
        return [
            'id' => $c->uuid, 'first_name' => $c->first_name, 'last_name' => $c->last_name, 'name' => $c->fullName(),
            'email' => $c->email, 'phone' => $c->phone, 'job_title' => $c->job_title, 'country' => $c->country, 'source' => $c->source,
            'company' => self::link($c->company), 'owner' => self::owner($c->owner), 'tags' => self::tags($c->tags),
            'created_at' => Present::time($c->created_at), 'updated_at' => Present::time($c->updated_at),
        ];
    }

    public static function company(Company $c): array
    {
        return [
            'id' => $c->uuid, 'name' => $c->name, 'domain' => $c->domain, 'industry' => $c->industry, 'country' => $c->country, 'notes' => $c->notes,
            'owner' => self::owner($c->owner), 'tags' => self::tags($c->tags),
            'contacts_count' => (int) $c->contacts_count, 'deals_count' => (int) $c->deals_count,
            'created_at' => Present::time($c->created_at), 'updated_at' => Present::time($c->updated_at),
        ];
    }

    /** Load "contact" and "company" through their visible() scope first, so a record the person may not read is not named. */
    public static function deal(Deal $d): array
    {
        return [
            'id' => $d->uuid, 'name' => $d->name, 'status' => $d->status,
            'amount' => self::amount($d->amount_cents), 'amount_status' => $d->amount_status, 'currency' => $d->currency,
            'pipeline' => ['id' => $d->pipeline->id, 'name' => $d->pipeline->name], 'stage' => ['id' => $d->stage->id, 'name' => $d->stage->name],
            'contact' => self::link($d->contact), 'company' => self::link($d->company), 'owner' => self::owner($d->owner), 'tags' => self::tags($d->tags),
            'expected_close_on' => $d->expected_close_on?->format('Y-m-d'), 'lost_reason' => $d->lost_reason, 'closed_at' => Present::time($d->closed_at),
            'created_at' => Present::time($d->created_at), 'updated_at' => Present::time($d->updated_at),
        ];
    }

    /** A pointer to a contact, company or deal. */
    public static function link(Contact|Company|Deal|null $r): ?array
    {
        return $r ? ['id' => $r->uuid, 'name' => $r instanceof Contact ? $r->fullName() : $r->name] : null;
    }

    public static function amountChange(DealAmountChange $c): array
    {
        return [
            'old_amount' => self::amount($c->old_amount_cents), 'old_currency' => $c->old_currency, 'old_status' => $c->old_status,
            'new_amount' => self::amount($c->new_amount_cents), 'new_currency' => $c->new_currency, 'new_status' => $c->new_status,
            'by' => $c->user?->name, 'at' => Present::time($c->created_at),
        ];
    }

    public static function activity(Activity $a): array
    {
        return [
            'id' => $a->id, 'kind' => $a->kind, 'body' => $a->body, 'by' => $a->user?->name,
            'due_at' => Present::time($a->due_at), 'completed_at' => Present::time($a->completed_at), 'at' => Present::time($a->created_at),
        ];
    }

    /** The workspace's own fields with this record's values. @param  Collection<int,CustomField>  $fields */
    public static function details(Collection $fields, ?array $values): array
    {
        return $fields->map(fn (CustomField $f) => [
            'field_id' => $f->id, 'name' => $f->name, 'kind' => $f->kind, 'options' => $f->kind === 'choice' ? array_values((array) $f->options) : [],
            'value' => isset($values[(string) $f->id]) ? (string) $values[(string) $f->id] : null,
        ])->values()->all();
    }

    public static function stage(PipelineStage $s): array
    {
        return ['id' => $s->id, 'name' => $s->name, 'position' => (int) $s->position, 'probability' => (int) $s->probability, 'kind' => $s->kind];
    }

    public static function pipeline(Pipeline $p): array
    {
        return ['id' => $p->id, 'name' => $p->name, 'is_default' => (bool) $p->is_default, 'stages' => $p->stages->map([self::class, 'stage'])->values()->all()];
    }

    /** @param  array<string,int>  $totals  cents per currency */
    public static function money(array $totals): object
    {
        return (object) array_map([self::class, 'amount'], $totals);
    }

    public static function trashItem(TrashItem $t): array
    {
        return [
            'id' => $t->id, 'kind' => $t->kind, 'title' => $t->title, 'detail' => $t->detail, 'deleted_by' => $t->deleted_by,
            'deleted_at' => Present::time($t->deleted_at), 'expires_at' => Present::time($t->expires_at),
        ];
    }

    /** Cents as a decimal string ("12500.50"); null when no amount is set, which is not the same as zero. */
    public static function amount(?int $cents): ?string
    {
        return $cents === null ? null : intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function owner(?Owner $o): ?array
    {
        return $o ? ['id' => $o->id, 'name' => $o->name] : null;
    }

    private static function tags(Collection $tags): array
    {
        return $tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values()->all();
    }
}
