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
            $q->where('lead_source_id', $source);
        }
        if ($owner = $f['owner'] ?? null) {
            $owner === 'none' ? $q->whereNull('owner_id') : $q->where('owner_id', $owner);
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
