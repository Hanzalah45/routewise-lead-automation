<?php

namespace App\Queries;

use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AuditTrail
{
    /** @param  string  $area  an action prefix such as "member" or "auth"; anything else is stripped */
    public function page(string $area = '', ?int $perPage = null): LengthAwarePaginator
    {
        $query = AuditLog::with('user')->orderByDesc('id');
        if ($prefix = $this->prefix($area)) {
            $query->where('action', 'like', $prefix.'.%');
        }

        return \App\Support\Paging::guard($query->paginate($perPage ?? \App\Support\Paging::size())->withQueryString());
    }

    public function prefix(string $area): string
    {
        return (string) preg_replace('/[^a-z_.]/', '', $area);
    }
}
