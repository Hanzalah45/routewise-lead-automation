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
        $query = Contact::visible()->with(['company', 'owner']);
        // Name order by default; "Newest first" is what someone who has just imported a file wants to see.
        ($filters['sort'] ?? '') === 'newest' ? $query->orderByDesc('id') : $query->orderByRaw('lower(coalesce(last_name, first_name, email)) asc')->orderBy('id');

        if ($term = trim((string) ($filters['q'] ?? ''))) {
            $query->where(function ($w) use ($term) {
                \App\Support\Like::any($w, ['first_name', 'last_name', 'email', 'phone'], $term);
                $w->orWhereHas('company', fn ($c) => \App\Support\Like::any($c, ['name'], $term));
            });
        }
        if ($tag = trim((string) ($filters['tag'] ?? ''))) {
            $query->whereHas('tags', fn ($t) => $t->where('tags.slug', \App\Models\Tag::slugOf($tag)));
        }
        if ($owner = $filters['owner'] ?? null) {
            $owner === 'none' ? $query->whereNull('owner_id') : (ctype_digit((string) $owner) ? $query->where('owner_id', $owner) : $query->whereRaw('1 = 0'));
        }

        return \App\Support\Paging::guard($query->paginate($perPage ?? \App\Support\Paging::size())->withQueryString());
    }
}
