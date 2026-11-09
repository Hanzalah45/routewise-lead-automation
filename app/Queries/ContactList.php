<?php

namespace App\Queries;

use App\Models\Contact;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** The Contacts list: search across name, email, phone and company, and an optional owner filter. */
class ContactList
{
    /** @param  array{q?:?string,owner?:?string}  $filters */
    public function page(array $filters, ?int $perPage = null): LengthAwarePaginator
    {
        $query = Contact::visible()->with(['company', 'owner'])->orderByRaw('lower(coalesce(last_name, first_name, email)) asc')->orderBy('id');

        if ($term = trim((string) ($filters['q'] ?? ''))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like)->orWhereHas('company', fn ($c) => $c->where('name', 'like', $like)));
        }
        if ($owner = $filters['owner'] ?? null) {
            $owner === 'none' ? $query->whereNull('owner_id') : $query->where('owner_id', $owner);
        }

        return \App\Support\Paging::guard($query->paginate($perPage ?? \App\Support\Paging::size())->withQueryString());
    }
}
