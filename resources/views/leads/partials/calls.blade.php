{{-- The calls the phone system reported for this lead, in order, with the gap since the call before. --}}
@php
    $callsTotal = \App\Models\CallRecord::where('lead_id', $lead->id)->count();
    $calls = \App\Models\CallRecord::where('lead_id', $lead->id)->with(['scores.scorer', 'scores.coachee', 'placedBy'])->orderByRaw('coalesce(started_at, created_at) desc')->limit(30)->get()->reverse()->values();
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $tone = ['connected' => 'bg-ok-soft text-ok', 'ended' => 'bg-ok-soft text-ok', 'missed' => 'bg-warn-soft text-warn', 'rejected' => 'bg-late-soft text-late'];
    $digits = fn (?string $n) => preg_replace('/[^\d+]/', '', (string) $n);
@endphp
@if ($calls->isNotEmpty() || \App\Services\Calls\ZoomConnection::isConnected())
<section class="border-t border-line px-5 py-6 lg:px-6" id="calls" aria-label="{{ __('Calls') }}">
    <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Calls') }} <span class="normal-case tracking-normal">· from the phone system, times in {{ $time->zone() }}</span></h2>
    @if ($callsTotal > $calls->count())<p class="mt-1 text-[12.5px] text-ink-3">Showing the latest {{ $calls->count() }} of {{ number_format($callsTotal) }}. All calls are on the <a href="{{ route('calls.focus') }}" class="text-accent hover:underline">{{ __('Calls') }}</a> page.</p>@endif
    <ul role="list" class="mt-3">
        @forelse ($calls as $i => $c)
            @php($prev = $i > 0 ? ($calls[$i - 1]->started_at ?? $calls[$i - 1]->created_at) : null)
            <li class="border-t border-line py-3 text-[13px] first:border-0">
                <div class="flex items-start justify-between gap-2"><b class="text-[14px]">Attempt {{ $callsTotal - $calls->count() + $i + 1 }} · {{ ['inbound' => 'Incoming', 'outbound' => 'Outgoing', 'unknown' => 'Call'][$c->direction] }}</b>
                    <span class="shrink-0 rounded-full px-2 py-0.5 text-[12px] font-medium {{ $tone[$c->status] ?? 'bg-surface-3 text-ink-2' }}">{{ \App\Models\CallRecord::STATUSES[$c->status] }}</span></div>
                <p class="text-ink-2">{{ $time->show($c->started_at ?? $c->created_at) }}@if ($c->talk_seconds) · talk time {{ intdiv($c->talk_seconds, 60) }} min {{ $c->talk_seconds % 60 }} s @endif</p>
                @if ($c->placedBy)<p class="text-ink-3">Placed from HizFlow by {{ $c->placedBy->name }}</p>@endif
                @if ($prev)<p class="text-ink-3">{{ ($c->started_at ?? $c->created_at)->diffForHumans($prev, \Carbon\CarbonInterface::DIFF_ABSOLUTE) }} after the previous call</p>@endif
                @if ($c->has_recording)
                    @if (auth()->user()->can('review') && \App\Services\Calls\ZoomConnection::hasApi())
                        <div class="mt-1.5"><audio controls preload="none" class="h-9 w-full" src="{{ route('calls.recording', $c) }}"></audio><p class="text-ink-3">{{ __('Played from Zoom through HizFlow. Each play is recorded in the audit log.') }}</p></div>
                    @else
                        <p class="text-ink-3">{{ __('A recording exists in Zoom. It is not downloaded or played here.') }}</p>
                    @endif
                @endif
                @if ($c->review_status === 'reviewed')<p class="text-ink-3">Reviewed by {{ $c->reviewer?->name }}@if ($c->review_note): {{ $c->review_note }}@endif</p>@endif
                @include('leads.partials.call-extras', ['c' => $c])
                @if (auth()->user()->canAct() && $lead->first_response_at === null && $c->wasAnswered())
                    <form method="post" action="{{ route('calls.contact', $c) }}" class="mt-2">@csrf<button type="submit" class="{{ $btn }}">{{ __('This was the first real contact') }}</button></form>
                @endif
            </li>
        @empty
            <li class="text-[13.5px] text-ink-3">{{ __('No calls reported for this lead yet.') }}</li>
        @endforelse
    </ul>
    <div class="mt-3 grid gap-2 text-[12.5px] text-ink-3">
        @if ($lead->phone && \App\Support\CallSettings::embeddedDialer() && \App\Services\Calls\ZoomConnection::isConnected() && auth()->user()->canAct())
            <div class="flex flex-wrap items-center gap-2"><button type="button" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3" data-dial-number="{{ $digits($lead->phone_e164 ?: $lead->phone) }}" data-dial-url="{{ route('leads.dial', $lead) }}">Call here</button><span>{{ __('Opens the Zoom Phone dialer in this page and dials.') }}</span></div>
        @endif
        @if ($lead->phone)
            <div class="flex flex-wrap items-center gap-2"><a class="{{ $btn }}" href="tel:{{ $digits($lead->phone) }}">Call {{ $lead->phone }}</a><span>{{ __('Opens your phone app. The call is added here when the phone system reports it.') }}</span></div>
            @if (\App\Services\Calls\ZoomConnection::isConnected())<div class="flex flex-wrap items-center gap-2"><a class="{{ $btn }}" href="zoomphonecall://{{ $digits($lead->phone) }}">Call in Zoom Phone</a><span>{{ __('Needs the Zoom desktop app.') }}</span></div>@endif
        @endif
    </div>
</section>
@endif
