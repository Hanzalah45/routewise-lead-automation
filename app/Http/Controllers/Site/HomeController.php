<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Visitors see the public site; people who are signed in go straight to their dashboard. */
    public function __invoke(Request $request): View|RedirectResponse
    {
        return $request->user() ? redirect()->route('dashboard') : view('site.home');
    }
}
