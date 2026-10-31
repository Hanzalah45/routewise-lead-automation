@extends('layouts.app')
@section('title', 'Calls')

@section('content')
@php($review = auth()->user()->can('review'))
<x-page-head title="Calls" sub="Calls your phone system reported. A call joins a lead only when exactly one lead has that number."/>

@if(! \App\Services\Calls\ZoomConnection::isConnected())
    <div class="notice mb-3">No phone system is connected, so no calls arrive here. <a href="{{ route('integrations.index') }}#zoom">See Integrations</a>.</div>
@endif

<section class="panel panel-flush">
    <div class="status-tabs" role="tablist">
        @foreach($tabs as $key => $label)
            @continue($key === 'unmatched' && ! $review)
            <a href="{{ route('calls.index', ['tab' => $key]) }}" class="{{ $tab === $key ? 'active' : '' }}">{{ $label }}<b>{{ $counts[$key] }}</b></a>
        @endforeach
    </div>
    <div class="table-scroll"><table class="table table-clean align-middle">
        <thead><tr><th>When</th><th>Call</th><th>Lead</th><th>Result</th><th>Review</th></tr></thead>
        <tbody>
        @forelse($rows as $c)
            <tr>
                <td class="text-nowrap">{{ $time->show($c->started_at ?? $c->created_at) }}</td>
                <td>{{ ['inbound' => 'Incoming', 'outbound' => 'Outgoing', 'unknown' => 'Call'][$c->direction] }}<span class="cell-sub">{{ $c->from_number ?? '?' }} → {{ $c->to_number ?? '?' }}</span></td>
                <td>@if($c->lead)<a href="{{ route('leads.show', $c->lead) }}#calls">{{ $c->lead->fullName() }}</a>@if($c->match_state === 'manual')<span class="cell-sub">attached by a person</span>@endif
                    @else<span class="text-muted-2">{{ $c->match_state === 'ambiguous' ? 'More than one lead has this number' : 'No lead has this number' }}</span>
                        @if($review)<form method="post" action="{{ route('calls.attach', $c) }}" class="d-flex gap-1 mt-1">@csrf<input class="form-control form-control-sm" name="lead" placeholder="Lead ID from its page address" aria-label="Lead ID" required><button class="btn btn-outline-secondary btn-sm" type="submit">Attach</button></form>@error('lead')<div class="text-danger fs-xs">{{ $message }}</div>@enderror @endif @endif</td>
                <td>{{ \App\Models\CallRecord::STATUSES[$c->status] }}@if($c->talk_seconds)<span class="cell-sub">talk time {{ intdiv($c->talk_seconds, 60) }} min {{ $c->talk_seconds % 60 }} s</span>@endif
                    @if($c->has_recording)
                        @if($review && \App\Services\Calls\ZoomConnection::hasApi())<audio controls preload="none" class="d-block mt-1" style="max-width:260px" src="{{ route('calls.recording', $c) }}"></audio>
                        @else<span class="cell-sub">Recording exists in Zoom (not played here)</span>@endif
                    @endif</td>
                <td>@if($c->review_status === 'reviewed')<span class="tag ok">Reviewed</span><span class="cell-sub">{{ $c->reviewer?->name }}@if($c->review_note): {{ $c->review_note }}@endif</span>
                    @elseif($review && $c->lead_id && $c->isFinal())<form method="post" action="{{ route('calls.review', $c) }}" class="d-flex gap-1">@csrf<input class="form-control form-control-sm" name="note" maxlength="500" placeholder="Note (optional)" aria-label="Review note"><button class="btn btn-outline-secondary btn-sm" type="submit">Mark reviewed</button></form>
                    @else<span class="text-muted-2">—</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="empty"><i class="bi bi-telephone"></i>No calls here.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
</section>
@if($review)
<section class="panel mt-3">
    <div class="panel-head"><div><h2>Call settings</h2><div class="sub">For managers, admins and owners</div></div></div>
    <div class="panel-body">
        <form method="post" action="{{ route('calls.settings') }}" class="row g-3">@csrf @method('PUT')
            @error('settings')<div class="col-12"><div class="notice" role="alert">{{ $message }}</div></div>@enderror
            <div class="col-12">
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="cs-dialer" name="embedded_dialer" value="1" @checked(old('embedded_dialer', \App\Support\CallSettings::embeddedDialer()))><label class="form-check-label" for="cs-dialer">Show the Zoom Phone dialer inside Routewise</label></div>
                <div class="form-text">Turn on only after Zoom is set up for it: the "Zoom Phone Smart Embed" app is installed in your Zoom account with this site's address in its approved domains, "Automatically Call From Third Party Apps" is on in Zoom Phone settings, and each person is signed in to the Zoom desktop app. Without that the dialer panel stays empty. Not yet confirmed against a live Zoom account.</div>
            </div>
            <div class="col-md-6">
                <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="cs-auto" name="auto_callback" value="1" @checked(old('auto_callback', \App\Support\CallSettings::autoCallback()))><label class="form-check-label" for="cs-auto">A missed incoming call from a known lead creates a "call back" follow-up</label></div>
                <label class="form-label fs-sm" for="cs-min">Call back after (minutes)</label><input class="form-control form-control-sm" type="number" id="cs-min" name="callback_minutes" min="5" max="1440" value="{{ old('callback_minutes', \App\Support\CallSettings::callbackMinutes()) }}" required>
                <div class="form-text">One follow-up per missed call, and none if the lead already has an open call follow-up.</div>
                <label class="form-label fs-sm mt-3" for="cs-words">Words to flag in transcripts</label><input class="form-control form-control-sm" id="cs-words" name="watch_words" maxlength="1200" placeholder="competitor name, refund, cancel" value="{{ old('watch_words', implode(', ', \App\Support\CallSettings::watchWords())) }}">
                <div class="form-text">Separated by commas. A flag only says the word appears in the transcript.</div>
            </div>
            <div class="col-md-6"><label class="form-label fs-sm" for="cs-rubric">Scorecard criteria</label>
                <textarea class="form-control form-control-sm" id="cs-rubric" name="rubric" rows="7" maxlength="2500" required>{{ old('rubric', collect(\App\Support\CallSettings::rubric())->map(fn ($r) => $r['label'].' | '.$r['weight'])->implode("\n")) }}</textarea>
                <div class="form-text">One per line: description | weight (1 to 100). Old scores keep the criteria they were given.</div></div>
            <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Save call settings</button></div>
        </form>
    </div>
</section>
@endif

<p class="fs-sm text-muted-2 mt-3">"Connected" means the phone system says the call was answered. It does not say anything useful was discussed, so it never counts as first contact until a person confirms it on the lead.</p>
@endsection
