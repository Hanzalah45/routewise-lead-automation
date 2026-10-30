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

        return view('coaching.index', [
            'mine' => $query()->whereIn('coachee_owner_id', $mine)->whereNotNull('coaching_note')->limit(50)->get(),
            'all' => $request->user()->can('review') ? $query()->limit(50)->get() : collect(),
            'linked' => $mine->isNotEmpty(),
        ]);
    }

    public function seen(Request $request, string $score): RedirectResponse
    {
        $mine = Owner::where('user_id', $request->user()->id)->pluck('id');
        $row = CallScore::whereIn('coachee_owner_id', $mine)->where('uuid', $score)->firstOrFail();
        $row->forceFill(['coaching_seen_at' => now()])->save();

        return back()->with('status', 'Marked as read.');
    }
}
