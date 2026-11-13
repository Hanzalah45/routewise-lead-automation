<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Tag;
use App\Support\Like;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * One search box for everything: leads, contacts, companies, deals and tags. Each section shows the first few matches and says how many there are in all,
 * with a link to the full list. Every query goes through the same "who may see this" rules as the lists.
 */
class SearchController extends Controller
{
    private const SHOW = 8;

    public function __invoke(Request $request): View
    {
        $q = trim((string) preg_replace('/\s+/u', ' ', (string) $request->query('q', '')));
        $q = mb_substr($q, 0, 100);
        $tooShort = $q !== '' && mb_strlen($q) < 2;
        $results = null;

        if ($q !== '' && ! $tooShort) {
            // A number (at least 6 digits, no letters) is looked up as a phone number, however it was typed.
            $digits = preg_match('/[\p{L}]/u', $q) ? '' : preg_replace('/\D+/', '', $q);
            $phone = strlen($digits) >= 6 ? $digits : null;
            $clean = fn (string $col) => "replace(replace(replace(replace(replace({$col}, ' ', ''), '-', ''), '(', ''), ')', ''), '.', '')";

            $leads = Lead::visible()->where(function ($w) use ($q, $phone, $clean) {
                Like::any($w, ['first_name', 'last_name', 'email', 'company', 'job_title'], $q);
                if ($phone) {
                    $w->orWhereRaw($clean('phone').' like ?', [Like::pattern($phone)])->orWhere('phone_e164', 'like', Like::pattern($phone));
                }
            });
            $contacts = Contact::visible()->where(function ($w) use ($q, $phone, $clean) {
                Like::any($w, ['first_name', 'last_name', 'email', 'job_title'], $q);
                if ($phone) {
                    $w->orWhereRaw($clean('phone').' like ?', [Like::pattern($phone)]);
                }
            });
            $companies = Company::visible()->where(fn ($w) => Like::any($w, ['name', 'domain'], $q));
            $deals = Deal::visible()->where(fn ($w) => Like::any($w, ['name'], $q));
            $tags = Tag::query()->where(fn ($w) => Like::any($w, ['name'], $q));

            $results = [
                'leads' => [(clone $leads)->count(), $leads->with(['owner', 'tags'])->orderByDesc('received_at')->orderByDesc('id')->limit(self::SHOW)->get()],
                'contacts' => [(clone $contacts)->count(), $contacts->with('company')->orderBy('last_name')->orderBy('first_name')->limit(self::SHOW)->get()],
                'companies' => [(clone $companies)->count(), $companies->orderBy('name')->limit(self::SHOW)->get()],
                'deals' => [(clone $deals)->count(), $deals->orderByDesc('id')->limit(self::SHOW)->get()],
                'tags' => [(clone $tags)->count(), $tags->withCount('leads')->orderBy('name')->limit(self::SHOW)->get()],
            ];
        }

        return view('search', ['q' => $q, 'tooShort' => $tooShort, 'results' => $results, 'show' => self::SHOW,
            'any' => $results && collect($results)->sum(fn ($r) => $r[0]) > 0]);
    }
}
