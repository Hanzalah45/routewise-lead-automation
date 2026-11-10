<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Old list addresses (/leads, /inbox, /deals) still work for bookmarks and emails: they land on the current screen with the same filters. */
class ListRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect()->route($request->route()->defaults['to'], $request->query());
    }
}
