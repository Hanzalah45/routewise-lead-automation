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
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        $rows = match ($kind) {
            'contacts' => Contact::visible()->with('company')
                ->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like))
                ->orderByRaw('lower(coalesce(last_name, first_name, email))')->limit(self::LIMIT + 1)->get()
                ->map(fn (Contact $c) => ['value' => (string) $c->id, 'label' => $c->fullName(), 'sub' => collect([$c->email, $c->company?->name])->filter()->implode(' · ')]),
            'companies' => Company::visible()
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('domain', 'like', $like))
                ->orderBy('name')->limit(self::LIMIT + 1)->get()
                ->map(fn (Company $c) => ['value' => (string) $c->id, 'label' => $c->name, 'sub' => (string) $c->domain]),
            'leads' => Lead::visible()
                ->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('company', 'like', $like)->orWhere('phone', 'like', $like))
                ->orderByDesc('id')->limit(self::LIMIT + 1)->get()
                ->map(fn (Lead $l) => ['value' => $l->uuid, 'label' => $l->fullName(), 'sub' => collect([$l->company, $l->email])->filter()->implode(' · ')]),
            default => abort(404),
        };

        return response()->json(['options' => $rows->take(self::LIMIT)->values(), 'more' => $rows->count() > self::LIMIT]);
    }
}
