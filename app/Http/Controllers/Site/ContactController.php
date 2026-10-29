<?php

namespace App\Http\Controllers\Site;

use App\Actions\Site\SubmitContactRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Site\ContactRequestForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function show(Request $request): View
    {
        return view('site.pages.contact', ['renderedAt' => time(), 'interest' => $request->query('interest')]);
    }

    public function store(ContactRequestForm $request, SubmitContactRequest $submit): RedirectResponse
    {
        // Automated posts get the same friendly answer as people, so a bot learns nothing about what tripped it.
        if (! $request->looksAutomated()) {
            $submit->handle($request->validated(), $request->ip());
        }

        return redirect()->route('site.contact')->with('sent', true);
    }
}
