<?php

namespace App\Http\Controllers;

use App\Models\CallRecord;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Calls the phone provider reported, as a plain list: who, which way, how long, what came of it. Same data and rules as the classic calls
 * page (everyone reads the calls of leads they may read; unmatched calls and review are for managers and above).
 */
class CallsFocusController extends Controller
{
    public function __invoke(Request $request): View
    {
        $review = $request->user()->can('review');
        $tab = array_key_exists((string) $request->query('tab'), CallController::TABS) ? (string) $request->query('tab') : 'all';
        if ($tab === 'unmatched' && ! $review) {
            $tab = 'all';
        }

        $base = fn () => CallRecord::visible();
        $unreviewed = fn () => $base()->where('review_status', 'unreviewed')->whereNotNull('lead_id')->whereIn('status', ['ended', 'missed', 'rejected', 'voicemail']);
        $query = $base()->with('lead')->orderByRaw('coalesce(started_at, created_at) desc');
        match ($tab) {
            'unmatched' => $query->whereNull('lead_id'),
            'unreviewed' => $query->where('review_status', 'unreviewed')->whereNotNull('lead_id')->whereIn('status', ['ended', 'missed', 'rejected', 'voicemail']),
            default => null,
        };

        return view('calls-focus', [
            'tab' => $tab,
            'review' => $review,
            'rows' => $query->paginate(25)->withQueryString(),
            'counts' => ['all' => $base()->count(), 'unmatched' => $review ? $base()->whereNull('lead_id')->count() : 0, 'unreviewed' => $unreviewed()->count()],
            // Only needed when a call has no lead yet: the person picks one instead of copying an address.
            'leadChoices' => $review ? \App\Models\Lead::query()->visible()->orderByDesc('id')->limit(100)->get(['uuid', 'first_name', 'last_name', 'email', 'company']) : collect(),
            'connected' => \App\Services\Calls\ZoomConnection::isConnected(),
        ]);
    }
}
