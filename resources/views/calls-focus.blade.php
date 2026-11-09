@extends('layouts.shell')
@section('title', 'Calls')

@php
    $time = app(\App\Support\WorkspaceTime::class);
    $ic = [
        'in' => 'M17 7 7 17M7 8v9h9',
        'out' => 'M7 17 17 7M8 7h9v9',
        'missed' => 'M4 4l16 16M5 4h4l2 5-2.5 1.5a11 11 0 0 0 2 2.7M15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6',
        'phone' => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z',
    ];
    $dur = fn ($s) => $s ? ($s >= 60 ? intdiv($s, 60).' min '.($s % 60).' s' : $s.' s') : null;
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="px-5 pt-6 pb-3 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Calls</h1>
        <p class="mt-1 text-[14px] text-ink-2">Calls your phone system reported. A call joins a lead only when exactly one lead has that number.</p>
        <nav class="mt-4 flex flex-wrap gap-1 text-[13px]" aria-label="Filter">
            @foreach (['all' => 'All calls', 'unmatched' => 'Needs a lead', 'unreviewed' => 'Not reviewed'] as $key => $label)
                @continue($key === 'unmatched' && ! $review)
                <a href="{{ route('calls.focus', ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif
                   class="whitespace-nowrap rounded-lg px-3 py-1.5 font-medium transition {{ $tab === $key ? 'bg-surface-3 text-ink' : 'text-ink-3 hover:text-ink' }}">{{ $label }} <span class="ms-1 text-ink-3">{{ $counts[$key] }}</span></a>
            @endforeach
        </nav>
    </header>

    @unless ($connected)
        <p class="mx-5 mb-2 rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-ink md:mx-8">No phone system is connected, so no calls arrive here. <a class="font-medium underline" href="{{ route('integrations.index') }}#zoom">Connect one in Settings</a>.</p>
    @endunless

    <div class="min-h-0 flex-1 overflow-y-auto border-t border-line">
        <div class="hidden items-center gap-x-4 border-b border-line px-5 py-2 text-[11.5px] font-medium uppercase tracking-wide text-ink-3 md:flex md:px-8" aria-hidden="true">
            <span class="min-w-0 flex-1">Caller</span><span class="w-36 shrink-0">Result and length</span><span class="w-36 shrink-0">When (workspace time)</span><span class="w-60 shrink-0 text-end">Action</span>
        </div>
        <ul role="list">
            @forelse ($rows as $c)
                @php
                    $missed = in_array($c->status, ['missed', 'rejected', 'voicemail'], true);
                    $dir = $missed ? 'missed' : ($c->direction === 'inbound' ? 'in' : ($c->direction === 'outbound' ? 'out' : 'phone'));
                    $who = $c->direction === 'outbound' ? $c->to_number : $c->from_number;
                @endphp
                <li class="rise flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line px-5 py-3.5 md:px-8" style="--i: {{ min($loop->index, 8) }}">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full {{ $missed ? 'bg-late-soft text-late' : 'bg-surface-3 text-ink-2' }}">
                        <svg viewBox="0 0 24 24" class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic[$dir] }}"/></svg>
                    </span>
                    <div class="min-w-0 flex-1 basis-56">
                        @if ($c->lead)
                            <a href="{{ route('leads.focus', $c->lead->uuid) }}" class="block truncate text-[14.5px] font-semibold hover:text-accent">{{ $c->lead->fullName() }}</a>
                        @else
                            <p class="truncate text-[14.5px] font-semibold text-ink-2">{{ $who ?: 'Unknown number' }}</p>
                        @endif
                        <p class="truncate text-[13px] text-ink-3">
                            {{ ['inbound' => 'Incoming', 'outbound' => 'Outgoing', 'unknown' => 'Call'][$c->direction] ?? 'Call' }}
                            @if ($c->lead) · <span class="clock">{{ $who ?: '—' }}</span>@endif
                            @if ($c->match_state === 'manual') · attached by a person @endif
                            @if (! $c->lead) · {{ $c->match_state === 'ambiguous' ? 'More than one lead has this number' : 'No lead has this number' }} @endif
                        </p>
                    </div>
                    <div class="w-36 shrink-0 text-[13px]">
                        <p class="{{ $missed ? 'font-medium text-late' : 'text-ink' }}">{{ \App\Models\CallRecord::STATUSES[$c->status] ?? ucfirst((string) $c->status) }}</p>
                        <p class="text-ink-3">{{ $dur($c->talk_seconds) ?? ($missed ? 'not answered' : '') }}</p>
                    </div>
                    <p class="w-36 shrink-0 text-[13px] text-ink-3">{{ $time->show($c->started_at ?? $c->created_at, 'j M, H:i') }}</p>
                    <div class="flex w-full shrink-0 items-center gap-2 md:w-60 md:justify-end">
                        @if ($c->review_status === 'reviewed')
                            <span class="inline-flex items-center gap-1.5 text-[12.5px] text-ok"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg>Reviewed</span>
                        @elseif ($review && $c->lead_id && $c->isFinal())
                            <form method="post" action="{{ route('calls.review', $c) }}">@csrf<button class="h-8 rounded-lg border border-line px-3 text-[12.5px] font-medium text-ink-2 transition hover:border-line-strong hover:text-ink">Mark as reviewed</button></form>
                        @elseif ($review && ! $c->lead_id)
                            <form method="post" action="{{ route('calls.attach', $c) }}" class="flex gap-2">@csrf
                                <select name="lead" required aria-label="Which lead was this call with?" class="h-8 w-44 rounded-lg border border-line bg-surface-2 px-2 text-[12.5px] outline-none focus:border-accent"><option value="">Choose the lead…</option>@foreach ($leadChoices as $lc)<option value="{{ $lc->uuid }}">{{ $lc->fullName() }}{{ $lc->company ? ' · '.$lc->company : '' }}</option>@endforeach</select>
                                <button class="h-8 rounded-lg bg-accent px-3 text-[12.5px] font-medium text-accent-ink">Attach</button>
                            </form>
                        @endif
                    </div>
                    @unless ($c->lead_id)
                        @error('lead')
                            <p class="w-full text-[12.5px] text-late">{{ $message }}</p>
                        @enderror
                    @endunless
                </li>
            @empty
                <li class="px-6 py-20 text-center">
                    <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-surface-3 text-ink-3"><svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic['phone'] }}"/></svg></span>
                    <p class="mt-3 text-[15px] font-medium">No calls here.</p>
                    <p class="mt-1 text-[13px] text-ink-3">Calls appear the moment your phone system reports them.</p>
                </li>
            @endforelse
        </ul>
        @if ($rows->hasPages())
            <div class="flex items-center justify-between px-5 py-4 text-[13px] md:px-8">
                @if ($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Newer</a>@else<span></span>@endif
                @if ($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Older</a>@endif
            </div>
        @endif
        @if ($review)<p class="px-5 pb-6 text-[13px] text-ink-3 md:px-8"><a href="{{ route('calls.index') }}" class="underline hover:text-ink">Call settings, scorecards and recordings</a> are on the classic calls page.</p>@endif
    </div>
</div>
@endsection
