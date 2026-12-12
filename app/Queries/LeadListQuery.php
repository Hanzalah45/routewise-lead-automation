<?php

namespace App\Queries;

use App\Models\Lead;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The filters on the Leads page. Every query runs inside the current workspace through the Lead model's scope. */
class LeadListQuery
{
    /** @param  array<string,mixed>  $filters  status, tier, source, owner, sla, q */
    public function page(array $filters, ?int $perPage = null): LengthAwarePaginator
    {
        return \App\Support\Paging::guard($this->filtered($filters)->orderByDesc('received_at')->orderByDesc('id')->paginate($perPage ?? \App\Support\Paging::size())->withQueryString());
    }

    /** @return Collection<string,int> lead count per status */
    public function statusCounts(): Collection
    {
        return Lead::visible()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
    }

    /** @param  Collection<string,int>  $counts */
    public function attention(Collection $counts): int
    {
        return ($counts[Lead::STATUS_DEAD] ?? 0) + ($counts[Lead::STATUS_RETRYING] ?? 0) + ($counts[Lead::STATUS_HELD] ?? 0);
    }

    /** The filtered query, for the list and for the export, so both always mean the same leads. */
    public function query(array $filters): Builder
    {
        return $this->filtered($filters);
    }

    /**
     * Narrows to leads whose own field (leads.custom) has a value. A field that does not exist (any more) matches nothing, rather than being ignored.
     * Text fields match part of the text; number, date, choice and yes/no fields match exactly. With a field but no value, only leads that have any value for it.
     */
    private function customField(Builder $q, string $fieldId, string $value): void
    {
        $field = ctype_digit($fieldId) ? \App\Models\CustomField::find((int) $fieldId) : null;
        if (! $field) {
            $q->whereRaw('1 = 0');

            return;
        }
        $expr = \App\Support\SqlDialect::jsonText('leads.custom', '"'.$field->id.'"');
        if ($value === '') {
            $q->whereRaw("{$expr} IS NOT NULL AND {$expr} <> ''");

            return;
        }
        match ($field->kind) {
            'text' => $q->whereRaw("lower({$expr}) LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($value)).'%']),
            'number' => is_numeric($value) ? $q->whereRaw(\App\Support\SqlDialect::number($expr).' = '.\App\Support\SqlDialect::number('?'), [$value]) : $q->whereRaw('1 = 0'),
            'yes_no' => in_array(strtolower($value), ['yes', '1', 'true'], true) ? $q->whereRaw("{$expr} IN (".(\App\Support\SqlDialect::isPgsql() ? '' : '1, ')."'1', 'true')") : $q->whereRaw("{$expr} IN (".(\App\Support\SqlDialect::isPgsql() ? '' : '0, ')."'0', 'false')"),
            default => $q->whereRaw("{$expr} = ?", [$value]),
        };
    }

    private function filtered(array $f): Builder
    {
        $q = Lead::visible()->with(['owner', 'source', 'tags']);

        if ($tag = trim((string) ($f['tag'] ?? ''))) {
            // A tag that does not exist (any more) matches nothing, rather than being ignored: the list must not quietly show everything.
            $tagId = \App\Models\Tag::where('slug', \App\Models\Tag::slugOf($tag))->value('id');
            $tagId
                ? $q->whereIn('leads.id', \Illuminate\Support\Facades\DB::table('lead_tag')->where('tag_id', $tagId)->select('lead_id'))
                : $q->whereRaw('1 = 0');
        }
        if (($fieldId = $f['field'] ?? null) !== null && $fieldId !== '') {
            $this->customField($q, (string) $fieldId, trim((string) ($f['fv'] ?? '')));
        }
        if ($since = $f['since'] ?? null) {
            $days = ['today' => 1, '7' => 7, '30' => 30][$since] ?? null;
            if ($days) {
                $q->where('received_at', '>=', app(\App\Support\WorkspaceTime::class)->startOfToday()->subDays($days - 1));   // the workspace's days, counting today
            }
        }

        if ($status = $f['status'] ?? null) {
            $status === 'attention'
                ? $q->whereIn('status', [Lead::STATUS_DEAD, Lead::STATUS_RETRYING, Lead::STATUS_HELD])
                : $q->where('status', $status);
        }
        if ($tier = $f['tier'] ?? null) {
            $q->where('tier', $tier);
        }
        if ($temperature = $f['temperature'] ?? null) {
            $q->where('temperature', $temperature);
        }
        if ($from = $f['from'] ?? null) {
            // A day means the workspace's day, not the server's.
            $q->where('received_at', '>=', app(\App\Support\WorkspaceTime::class)->parse(\Illuminate\Support\Carbon::parse($from)->format('Y-m-d').'T00:00'));
        }
        if ($to = $f['to'] ?? null) {
            $q->where('received_at', '<=', app(\App\Support\WorkspaceTime::class)->parse(\Illuminate\Support\Carbon::parse($to)->format('Y-m-d').'T23:59')->endOfMinute());
        }
        if ($source = $f['source'] ?? null) {
            ctype_digit((string) $source) ? $q->where('lead_source_id', $source) : $q->whereRaw('1 = 0');   // text in an id filter matches nothing, on every database
        }
        if ($owner = $f['owner'] ?? null) {
            $owner === 'none' ? $q->whereNull('owner_id') : (ctype_digit((string) $owner) ? $q->where('owner_id', $owner) : $q->whereRaw('1 = 0'));
        }
        if ($sla = $f['sla'] ?? null) {
            match ($sla) {
                'breached' => $q->where('sla_status', 'breached'),
                'open' => $q->whereNull('closed_at')->whereNull('first_response_at')->whereIn('sla_status', ['pending', 'breached']),
                'fast' => $q->where('fast_track', true),
                default => null,
            };
        }
        if ($term = trim((string) ($f['q'] ?? ''))) {
            \App\Support\Like::any($q, ['first_name', 'last_name', 'email', 'company', 'uuid'], $term);
        }

        return $q;
    }
}
