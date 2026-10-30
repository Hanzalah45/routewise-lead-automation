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
    public function page(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        return $this->filtered($filters)->orderByDesc('received_at')->orderByDesc('id')->paginate($perPage)->withQueryString();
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

    private function filtered(array $f): Builder
    {
        $q = Lead::visible()->with(['owner', 'source']);

        if ($status = $f['status'] ?? null) {
            $status === 'attention'
                ? $q->whereIn('status', [Lead::STATUS_DEAD, Lead::STATUS_RETRYING, Lead::STATUS_HELD])
                : $q->where('status', $status);
        }
        if ($tier = $f['tier'] ?? null) {
            $q->where('tier', $tier);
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
                'open' => $q->whereNull('first_response_at')->whereIn('sla_status', ['pending', 'breached']),
                'fast' => $q->where('fast_track', true),
                default => null,
            };
        }
        if ($term = trim((string) ($f['q'] ?? ''))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $q->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                ->orWhere('email', 'like', $like)->orWhere('company', 'like', $like)->orWhere('uuid', 'like', $like));
        }

        return $q;
    }
}
