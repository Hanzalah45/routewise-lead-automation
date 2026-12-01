<?php

namespace App\Http\Controllers;

use App\Models\Mention;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Told you" inside the product: what teammates asked you to look at, newest first. Everyone sees only their own. Opening one marks it read. */
class MentionController extends Controller
{
    public function index(Request $request): View
    {
        $rows = Mention::for($request->user())->with('lead:id,uuid,first_name,last_name,erased_at')->orderByDesc('id');

        return view('mentions.index', [
            'mentions' => \App\Support\Paging::guard($rows->paginate(\App\Support\Paging::size())->withQueryString()),
            'unread' => Mention::for($request->user())->unread()->count(),
        ]);
    }

    /** Marks one as read and goes to its lead. A lead the person may no longer open answers "not found", like any other lead address. */
    public function open(Request $request, Mention $mention): RedirectResponse
    {
        abort_unless($mention->user_id === $request->user()->id, 404);
        $mention->read_at ??= now();
        $mention->save();

        return redirect()->route('leads.focus', $mention->lead->uuid);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $count = Mention::for($request->user())->unread()->update(['read_at' => now()]);

        return back()->with('status', $count ? __('All marked as read.') : __('Nothing was waiting.'));
    }
}
