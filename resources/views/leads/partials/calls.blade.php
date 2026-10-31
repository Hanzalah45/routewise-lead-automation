{{-- The calls the phone system reported for this lead, in order, with the gap since the call before. --}}
@php($calls = \App\Models\CallRecord::where('lead_id', $lead->id)->with(['scores.scorer', 'scores.coachee', 'placedBy'])->orderByRaw('coalesce(started_at, created_at)')->get())
@if($calls->isNotEmpty() || \App\Services\Calls\ZoomConnection::isConnected())
<section class="panel mb-3" id="calls">
    <div class="panel-head"><h2>Calls</h2><span class="sub">From the phone system, {{ $time->zone() }}</span></div>
    <div class="panel-body">
        @forelse($calls as $i => $c)
            @php($prev = $i > 0 ? ($calls[$i - 1]->started_at ?? $calls[$i - 1]->created_at) : null)
            <div class="mb-3 pb-3 border-bottom fs-sm">
                <div class="d-flex justify-content-between gap-2"><b>Attempt {{ $i + 1 }} · {{ ['inbound' => 'Incoming', 'outbound' => 'Outgoing', 'unknown' => 'Call'][$c->direction] }}</b>
                    <span class="tag {{ ['connected' => 'ok', 'ended' => 'ok', 'missed' => 'warn', 'rejected' => 'bad'][$c->status] ?? '' }}">{{ \App\Models\CallRecord::STATUSES[$c->status] }}</span></div>
                <div>{{ $time->show($c->started_at ?? $c->created_at) }}@if($c->talk_seconds) · talk time {{ intdiv($c->talk_seconds, 60) }} min {{ $c->talk_seconds % 60 }} s @endif</div>
                @if($c->placedBy)<div class="text-muted-2">Placed from Routewise by {{ $c->placedBy->name }}</div>@endif
                @if($prev)<div class="text-muted-2">{{ ($c->started_at ?? $c->created_at)->diffForHumans($prev, \Carbon\CarbonInterface::DIFF_ABSOLUTE) }} after the previous call</div>@endif
                @if($c->has_recording)
                    @if(auth()->user()->can('review') && \App\Services\Calls\ZoomConnection::hasApi())
                        <div class="mt-1"><audio controls preload="none" class="w-100" src="{{ route('calls.recording', $c) }}"></audio><div class="text-muted-2">Played from Zoom through Routewise. Each play is recorded in the audit log.</div></div>
                    @else
                        <div class="text-muted-2">A recording exists in Zoom. It is not downloaded or played here.</div>
                    @endif
                @endif
                @if($c->review_status === 'reviewed')<div class="text-muted-2">Reviewed by {{ $c->reviewer?->name }}@if($c->review_note): {{ $c->review_note }}@endif</div>@endif
                @include('leads.partials.call-extras', ['c' => $c])
                @if(auth()->user()->canAct() && $lead->first_response_at === null && $c->wasAnswered())
                    <form method="post" action="{{ route('calls.contact', $c) }}" class="mt-2">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">This was the first real contact</button></form>
                @endif
            </div>
        @empty
            <p class="fs-sm text-muted-2 mb-2">No calls reported for this lead yet.</p>
        @endforelse
        @if($lead->phone && \App\Support\CallSettings::embeddedDialer() && \App\Services\Calls\ZoomConnection::isConnected() && auth()->user()->canAct())
            <button type="button" class="btn btn-primary btn-sm me-2" data-dial-number="{{ preg_replace('/[^\d+]/', '', $lead->phone_e164 ?: $lead->phone) }}" data-dial-url="{{ route('leads.dial', $lead) }}"><i class="bi bi-telephone me-1"></i>Call here</button>
            <span class="fs-sm text-muted-2 me-3">Opens the Zoom Phone dialer in this page and dials. The other two buttons below open an app instead.</span>
        @endif
        @if($lead->phone)<a class="btn btn-outline-secondary btn-sm" href="tel:{{ preg_replace('/[^\d+]/', '', $lead->phone) }}">Call {{ $lead->phone }}</a>
            <span class="fs-sm text-muted-2 ms-2">Opens your phone app. The call is added here when the phone system reports it.</span>
            @if(\App\Services\Calls\ZoomConnection::isConnected())<a class="btn btn-outline-secondary btn-sm ms-2" href="zoomphonecall://{{ preg_replace('/[^\d+]/', '', $lead->phone) }}">Call in Zoom Phone</a><span class="fs-sm text-muted-2 ms-2">Needs the Zoom desktop app. Not confirmed against a live Zoom install.</span>@endif
        @endif
    </div>
</section>
@endif
