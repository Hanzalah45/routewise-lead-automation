<?php

namespace App\Queries;

use App\Models\Company;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CompanyList
{
    /** @param  array{q?:?string}  $filters */
    public function page(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = Company::with('owner')->withCount(['contacts', 'deals'])->orderByRaw('lower(name) asc');

        if ($term = trim((string) ($filters['q'] ?? ''))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('domain', 'like', $like)->orWhere('industry', 'like', $like));
        }

        return $query->paginate($perPage)->withQueryString();
    }
}
