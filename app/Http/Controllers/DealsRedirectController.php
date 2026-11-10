<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The old /deals address still works (bookmarks, emails): it lands on the Pipeline board with the same filters. */
class DealsRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect()->route('deals.focus', $request->query());
    }
}
