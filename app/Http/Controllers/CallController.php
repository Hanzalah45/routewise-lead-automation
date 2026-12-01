<?php

namespace App\Http\Controllers;

use App\Support\Say;
use App\Actions\Calls\LogCallOutcome;
use App\Actions\Calls\ScoreCall;
use App\Models\AuditLog;
use App\Models\CallRecord;
use App\Models\Lead;
use App\Services\Ai\CallSummarizer;
use App\Services\Calls\CallTranscripts;
use App\Services\Engage\SlaService;
use App\Support\CallSettings;
use App\Support\WorkspaceTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Calls the phone provider reported. Everyone reads the calls of leads they may read; calls that could not be matched to a lead are for
 * managers, admins and owners, who also attach them by hand and review them. A person decides whether a call counts as first contact.
 */
class CallController extends Controller
{
    public const TABS = ['all' => 'All calls', 'unmatched' => 'Needs a lead', 'unreviewed' => 'Not reviewed'];

    public function index(Request $request, WorkspaceTime $time): View
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'all';
        $base = fn () => CallRecord::visible();
        $query = $base()->with('lead')->orderByRaw('coalesce(started_at, created_at) desc');
        match ($tab) {
            'unmatched' => $query->whereNull('lead_id'),
            'unreviewed' => $query->where('review_status', 'unreviewed')->whereNotNull('lead_id')->whereIn('status', ['ended', 'missed', 'rejected', 'voicemail']),
            default => null,
        };

        return view('calls.index', [
            'tab' => $tab, 'tabs' => self::TABS, 'time' => $time, 'rows' => \App\Support\Paging::guard($query->paginate(\App\Support\Paging::size())->withQueryString()),
            'counts' => ['all' => $base()->count(), 'unmatched' => $base()->whereNull('lead_id')->count(), 'unreviewed' => $base()->where('review_status', 'unreviewed')->whereNotNull('lead_id')->whereIn('status', ['ended', 'missed', 'rejected', 'voicemail'])->count()],
        ]);
    }

    /** A manager attaches a call that the number could not place. The lead must be one they may read. */
    public function attach(Request $request, CallRecord $call): RedirectResponse
    {
        // The error is keyed to this call's own row, so only that row shows it.
        $uuid = trim((string) $request->input('lead', ''));
        $lead = $uuid !== '' && mb_strlen($uuid) <= 200 ? Lead::visible()->where('uuid', basename($uuid))->first() : null;
        if (! $lead) {
            return back()->withErrors(["lead_row_{$call->id}" => 'Pick a lead from the list first: search by name, email or company.']);
        }

        $call->forceFill(['lead_id' => $lead->id, 'match_state' => 'manual', 'logged_at' => null])->save();
        $lead->record('call_attached', $call->direction === 'unknown'
            ? Say::t(':user attached a call to this lead.', ['user' => $request->user()->name])
            : Say::t(':user attached a :direction call to this lead.', ['user' => $request->user()->name, 'direction' => strtolower((string) $call->direction)], words: ['direction']), ['call' => $call->uuid]);
        AuditLog::record('call.attached', $request->user(), $call, ['lead' => $lead->uuid]);

        return back()->with('status', __('Call attached to :full_name.', ['full_name' => $lead->fullName()]));
    }

    public function review(Request $request, CallRecord $call): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $call->forceFill(['review_status' => 'reviewed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'review_note' => $data['note'] ?? null])->save();
        $call->lead?->record('call_reviewed', filled($data['note'] ?? null)
            ? Say::t(':user reviewed a call: :note', ['user' => $request->user()->name, 'note' => (string) $data['note']])
            : Say::t(':user reviewed a call.', ['user' => $request->user()->name]), ['call' => $call->uuid]);
        AuditLog::record('call.reviewed', $request->user(), $call);

        return back()->with('status', __('Call marked as reviewed.'));
    }

    /** Plays a call recording through HizFlow so the Zoom token never reaches the browser. Managers only; every play is audited. */
    public function recording(Request $request, CallRecord $call, \App\Services\Calls\ZoomApi $api): \Symfony\Component\HttpFoundation\Response
    {
        abort_unless($call->has_recording && $api->configured(), 404);
        try {
            $meta = $api->recording((string) $call->recording_ref, $call->started_at, $call->provider_call_id);
            if ($meta !== null && filled($meta['url'])) {
                $body = $api->download($meta['url']);
            }
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        abort_unless(isset($body), 404);

        // The file is read whole (a call recording is a few hundred kilobytes) so the player gets a length and can seek: seen live, a streamed
        // answer without a length made Chrome show an endless duration and no seek bar.
        $bytes = '';
        while (! $body->eof() && strlen($bytes) < 60_000_000) {
            $bytes .= $body->read(65536);
        }
        $size = strlen($bytes);
        $headers = ['Content-Type' => $meta['type'], 'Accept-Ranges' => 'bytes', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline; filename="call-'.$call->uuid.'"'];

        $status = 200;
        if (preg_match('/^bytes=(\d*)-(\d*)$/', (string) $request->header('Range'), $m) && ($m[1] !== '' || $m[2] !== '')) {
            $from = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
            $to = $m[1] === '' || $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
            if ($from > $to || $from >= $size) {
                return response('', 416, ['Content-Range' => "bytes */{$size}"]);
            }
            $status = 206;
            $headers['Content-Range'] = "bytes {$from}-{$to}/{$size}";
            $bytes = substr($bytes, $from, $to - $from + 1);
        }
        // A browser asks for pieces while it plays and seeks; only the request for the start of the recording counts as a play.
        if ($status === 200 || str_starts_with($headers['Content-Range'], 'bytes 0-')) {
            AuditLog::record('call.recording_played', $request->user(), $call);
        }
        $headers['Content-Length'] = (string) strlen($bytes);

        return response($bytes, $status, $headers);
    }

    /** The person who made or took the call records what happened. A callback request becomes a follow-up. */
    public function outcome(Request $request, CallRecord $call, WorkspaceTime $time, LogCallOutcome $action): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'string', 'in:'.implode(',', array_keys(CallRecord::OUTCOMES))],
            'note' => ['nullable', 'string', 'max:500'],
            'callback_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);
        $action->handle($call, $request->user(), $data['outcome'], $data['note'] ?? null, filled($data['callback_at'] ?? null) ? $time->parse($data['callback_at']) : null);

        return back()->with('status', __('Call outcome saved.'));
    }

    public function transcript(Request $request, CallRecord $call, CallTranscripts $transcripts): RedirectResponse
    {
        $transcripts->fetch($call, $request->user());

        return back()->with('status', __('Transcript fetched from Zoom.'));
    }

    public function summary(Request $request, CallRecord $call, CallSummarizer $summarizer): RedirectResponse
    {
        $summarizer->summarise($call, $request->user());

        return back()->with('status', __('Summary drafted. Check it against the transcript before relying on it.'));
    }

    public function score(Request $request, CallRecord $call, ScoreCall $action): RedirectResponse
    {
        $data = $request->validate(['ratings' => ['required', 'array'], 'note' => ['nullable', 'string', 'max:500'], 'coaching_note' => ['nullable', 'string', 'max:1000']]);
        $score = $action->handle($call, $request->user(), $data['ratings'], $data['note'] ?? null, $data['coaching_note'] ?? null);

        return back()->with('status', __('Call scored: :percent%.', ['percent' => $score->percent]));
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['callback_minutes' => ['required', 'integer', 'between:5,1440'], 'watch_words' => ['nullable', 'string', 'max:1200'], 'rubric' => ['required', 'string', 'max:2500']]);
        // Check the scorecard first, so a bad line saves nothing at all (not "everything except the scorecard").
        if ($bad = CallSettings::saveRubric($data['rubric'], checkOnly: true)) {
            return back()->withInput()->withErrors(['rubric' => $bad]);
        }
        $problem = CallSettings::save($request->boolean('auto_callback'), (int) $data['callback_minutes'], (string) ($data['watch_words'] ?? ''), $request->boolean('embedded_dialer'))
            ?? CallSettings::saveRubric($data['rubric']);
        if ($problem) {
            return back()->withInput()->withErrors(['settings' => $problem]);
        }
        AuditLog::record('call.settings_changed', $request->user());

        return back()->with('status', __('Call settings saved.'));
    }

    /** A person says this call was the first real contact. The phone system only says it was answered. */
    public function contact(Request $request, CallRecord $call, SlaService $sla): RedirectResponse
    {
        $lead = $call->lead;
        if (! $lead) {
            return back()->with('error', __('This call is not attached to a lead yet.'));
        }
        if (! $call->wasAnswered()) {
            return back()->with('error', __('This call was not answered, so it cannot count as contact.'));
        }
        if ($lead->first_response_at !== null) {
            return back()->with('error', __('First contact was already recorded for this lead.'));
        }

        $sla->markContacted($lead, $request->user()->name, 'call', 'confirmed from a call', $call->answered_at);
        AuditLog::record('call.counted_as_contact', $request->user(), $call, ['lead' => $lead->uuid]);

        return back()->with('status', __('First contact recorded from this call.'));
    }
}
