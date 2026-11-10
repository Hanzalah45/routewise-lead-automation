<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Search-as-you-type for pickers that would otherwise list thousands of records. At most 20 matches, for the current workspace and
 * only records the person may read. Two characters at least, so nobody downloads the whole table by asking for "".
 */
class LookupController extends Controller
{
    public const LIMIT = 20;

    public function __invoke(Request $request, string $kind): JsonResponse
    {
        $term = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        if (mb_strlen($term) < 2) {
            return response()->json(['options' => [], 'more' => false]);
        }
        $in = fn ($query, array $columns) => \App\Support\Like::any($query, $columns, $term);

        $rows = match ($kind) {
            'contacts' => $in(Contact::visible()->with('company'), ['first_name', 'last_name', 'email', 'phone'])
                ->orderByRaw('lower(coalesce(last_name, first_name, email))')->limit(self::LIMIT + 1)->get()
                ->map(fn (Contact $c) => ['value' => (string) $c->id, 'label' => $c->fullName(), 'sub' => collect([$c->email, $c->company?->name])->filter()->implode(' · ')]),
            'companies' => $in(Company::visible(), ['name', 'domain'])
                ->orderBy('name')->limit(self::LIMIT + 1)->get()
                ->map(fn (Company $c) => ['value' => (string) $c->id, 'label' => $c->name, 'sub' => (string) $c->domain]),
            'leads' => $in(Lead::visible(), ['first_name', 'last_name', 'email', 'company', 'phone'])
                ->orderByDesc('id')->limit(self::LIMIT + 1)->get()
                ->map(fn (Lead $l) => ['value' => $l->uuid, 'label' => $l->fullName(), 'sub' => collect([$l->company, $l->email])->filter()->implode(' · ')]),
            default => abort(404),
        };

        return response()->json(['options' => $rows->take(self::LIMIT)->values(), 'more' => $rows->count() > self::LIMIT]);
    }
}
