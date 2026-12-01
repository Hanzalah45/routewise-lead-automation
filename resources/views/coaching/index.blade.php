@extends('layouts.shell')
@section('title', __('Coaching'))

@php
    $pill = 'inline-flex h-9 items-center gap-1.5 rounded-full px-3 text-[13px] font-medium transition';
    $tone = fn (int $p) => $p >= 75 ? 'bg-ok-soft text-ok' : ($p >= 50 ? 'bg-warn-soft text-warn' : 'bg-late-soft text-late');
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Coaching') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Scorecards and coaching notes managers left on calls. A score is a person\'s judgement of one call, from 0 to 100 percent.') }}</p>
    </header>
    @if ($canReview)
        <nav class="flex shrink-0 flex-wrap gap-1.5 border-t border-line px-5 py-3 md:px-8" aria-label="{{ __('View') }}">
            <a href="{{ route('coaching.index') }}" @if ($view === 'all') aria-current="page" @endif class="{{ $pill }} {{ $view === 'all' ? 'bg-accent-soft text-accent' : 'text-ink-2 hover:bg-surface-3' }}">{{ __('All scorecards') }}</a>
            <a href="{{ route('coaching.index', ['view' => 'mine']) }}" @if ($view === 'mine') aria-current="page" @endif class="{{ $pill }} {{ $view === 'mine' ? 'bg-accent-soft text-accent' : 'text-ink-2 hover:bg-surface-3' }}">Notes for me @if ($unread > 0)<span class="clock rounded-full bg-late px-1.5 text-[11.5px] text-late-ink" title="{{ __('Not marked as read yet') }}">{{ $unread }}</span>@endif</a>
        </nav>
    @endif

    @if ($view === 'mine')
        <section class="shrink-0 border-t border-line" aria-label="{{ __('Notes for me') }}">
            @if (! $linked)
                <p class="px-5 py-8 text-[13.5px] text-ink-2 md:px-8">{{ __('Your login is not linked to a lead owner profile, so no notes can be matched to you. An admin links it on the Lead owners page.') }}</p>
            @else
                <p class="px-5 pt-4 pb-2 text-[12.5px] text-ink-3 md:px-8">{{ __('From calls on leads that are yours. Newest first.') }}</p>
                <ul role="list">
                    @forelse ($rows as $s)
                        <li class="border-t border-line px-5 py-4 md:px-8">
                            <div class="flex items-center justify-between gap-3"><b class="truncate text-[14.5px]">{{ $s->call?->lead?->fullName() ?? 'A call' }}</b><span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ $tone($s->percent) }}" title="Score of this call, out of 100 percent">{{ $s->percent }}%</span></div>
                            <p class="mt-1.5 whitespace-pre-line break-words text-[14px]">{{ $s->coaching_note }}</p>
                            <p class="mt-1 text-[12.5px] text-ink-3">From {{ $s->scorer?->name ?? 'a manager' }}, {{ $s->created_at->diffForHumans() }}@if ($s->call?->lead) · <a href="{{ route('leads.show', $s->call->lead) }}#calls" class="text-accent hover:underline">Open the call</a>@endif</p>
                            @if ($s->coaching_seen_at)
                                <p class="mt-2 text-[12.5px] text-ink-3">{{ __('You marked this as read.') }}</p>
                            @else
                                <form method="post" action="{{ route('coaching.seen', $s->uuid) }}" class="mt-2">@csrf<button type="submit" class="{{ $btn }}">{{ __('Mark as read') }}</button></form>
                            @endif
                        </li>
                    @empty
                        <li class="border-t border-line px-6 py-16 text-center text-[14px] text-ink-3">{{ __('No coaching notes for you yet.') }}</li>
                    @endforelse
                </ul>
            @endif
            <x-ui.pager :page="$rows" noun="notes"/>
        </section>
    @else
        <section class="shrink-0 border-t border-line" aria-label="{{ __('All scorecards') }}">
            <div class="overflow-x-auto"><div class="min-w-[880px]">
            <div class="hidden items-center gap-x-4 border-b border-line px-5 py-2 text-[12px] font-medium uppercase tracking-wide text-ink-3 md:flex md:px-8" aria-hidden="true"><span class="w-40 shrink-0">{{ __('Lead') }}</span><span class="w-32 shrink-0">{{ __('Owner') }}</span><span class="w-16 shrink-0 text-end">{{ __('Score') }}</span><span class="w-36 shrink-0">{{ __('Scored by') }}</span><span class="min-w-0 flex-1">{{ __('Coaching note') }}</span><span class="w-16 shrink-0">{{ __('Read') }}</span></div>
            <ul role="list">
                @forelse ($rows as $s)
                    <li class="flex flex-wrap items-start gap-x-4 gap-y-1 border-b border-line px-5 py-3 text-[13.5px] md:px-8 md:flex-nowrap">
                        <span class="w-40 shrink-0 truncate">@if ($s->call?->lead)<a href="{{ route('leads.show', $s->call->lead) }}#calls" class="text-accent hover:underline">{{ $s->call->lead->fullName() }}</a>@else<span class="text-ink-3">{{ __('No lead') }}</span>@endif</span>
                        <span class="w-32 shrink-0 truncate">{{ $s->coachee?->name ?? 'Unassigned' }}</span>
                        <span class="w-16 shrink-0 text-end"><span class="clock rounded-full px-2 py-0.5 text-[12px] font-medium {{ $tone($s->percent) }}" title="Score out of 100 percent">{{ $s->percent }}%</span></span>
                        <span class="w-36 shrink-0"><span class="block truncate">{{ $s->scorer?->name }}</span><span class="block text-[12px] text-ink-3">{{ $s->created_at->diffForHumans() }}</span></span>
                        <span class="min-w-0 flex-1 basis-48 whitespace-pre-line break-words text-ink-2">{{ $s->coaching_note ?? 'No note' }}</span>
                        <span class="w-16 shrink-0">@if (! $s->coaching_note)<span class="text-ink-3">{{ __('No note') }}</span>@elseif ($s->coaching_seen_at)<span class="rounded-full bg-ok-soft px-2 py-0.5 text-[12px] font-medium text-ok">{{ __('Read') }}</span>@else<span class="rounded-full bg-surface-3 px-2 py-0.5 text-[12px] font-medium text-ink-2">{{ __('Not yet') }}</span>@endif</span>
                    </li>
                @empty
                    <li class="px-6 py-16 text-center text-[14px] text-ink-3">{{ __('No scorecards yet. Score an answered call on its lead page.') }} <a href="{{ route('calls.focus') }}" class="font-medium text-accent hover:underline">{{ __('Go to Calls') }}</a></li>
                @endforelse
            </ul>
            </div></div>
            <x-ui.pager :page="$rows" noun="scorecards"/>
        </section>
    @endif
</div>
@endsection
