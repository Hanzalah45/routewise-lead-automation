<?php

namespace App\Http\Controllers;

use App\Models\CallScore;
use App\Models\Owner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Coaching notes. A person sees the notes left for the owner profile linked to their login, and nobody else's. People who may review calls also
 * see every scorecard, to follow up. Opening the page does not mark a note as read: the person says they have read it.
 */
class CoachingController extends Controller
{
    public function index(Request $request): View
    {
        $mine = Owner::where('user_id', $request->user()->id)->pluck('id');
        $query = fn () => CallScore::with(['call.lead', 'scorer', 'coachee'])->latest('id');

        $canReview = $request->user()->can('review');
        $view = $canReview && $request->query('view') !== 'mine' ? 'all' : 'mine';
        $mineQuery = $query()->whereIn('coachee_owner_id', $mine)->whereNotNull('coaching_note');
        $rows = $view === 'all' ? $query() : $mineQuery;

        return view('coaching.index', [
            'view' => $view,
            'canReview' => $canReview,
            'rows' => \App\Support\Paging::guard($rows->paginate(\App\Support\Paging::size())->withQueryString()),
            'unread' => $mine->isEmpty() ? 0 : CallScore::whereIn('coachee_owner_id', $mine)->whereNotNull('coaching_note')->whereNull('coaching_seen_at')->count(),
            'linked' => $mine->isNotEmpty(),
        ]);
    }

    public function seen(Request $request, string $score): RedirectResponse
    {
        $mine = Owner::where('user_id', $request->user()->id)->pluck('id');
        $row = CallScore::whereIn('coachee_owner_id', $mine)->where('uuid', $score)->firstOrFail();
        $row->forceFill(['coaching_seen_at' => now()])->save();

        return back()->with('status', __('Marked as read.'));
    }
}
