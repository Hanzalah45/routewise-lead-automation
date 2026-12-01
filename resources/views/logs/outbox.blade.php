@extends('layouts.shell')
@section('title', __('Outbox'))

@php
    $pill = 'inline-flex h-9 items-center rounded-full px-3 text-[13px] font-medium transition';
    $channel = request('channel');
    $tone = ['sent' => 'bg-ok-soft text-ok', 'failed' => 'bg-late-soft text-late', 'skipped' => 'bg-warn-soft text-warn', 'pending' => 'bg-accent-soft text-accent'];
    $words = ['sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'Skipped', 'pending' => 'Waiting to be sent'];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Outbox') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Alerts to owners and managers, and what happened to each one.') }}</p>
    </header>
    <p class="mx-5 mb-3 shrink-0 rounded-xl bg-surface-3 px-4 py-2.5 text-[13px] text-ink-2 md:mx-8" role="note"><b class="text-ink">{{ __('Each alert says what happened.') }}</b> "Sent" means the mail service or Slack accepted it. "Skipped" means nothing could carry it, and the reason is shown. @unless (\App\Actions\Leads\SendLeadEmail::delivers())Email sending is not switched on, so email alerts wait here until it is. @endunless @if (config('routewise.public_demo'))The public demo never sends anything.@endif</p>
    <nav class="flex shrink-0 flex-wrap gap-1.5 border-t border-line px-5 py-3 md:px-8" aria-label="{{ __('Filter by channel') }}">
        @foreach ([null => 'All', 'slack' => 'Slack', 'email' => 'Email'] as $k => $text)
            <a href="{{ route('outbox.index', array_filter(['channel' => $k])) }}" @if (($channel ?: null) === $k) aria-current="page" @endif class="{{ $pill }} {{ ($channel ?: null) === $k ? 'bg-accent-soft text-accent' : 'text-ink-2 hover:bg-surface-3' }}">{{ $text }}</a>
        @endforeach
    </nav>

    <ul role="list" class="shrink-0">
        @forelse ($messages as $m)
            <li class="flex items-start gap-4 border-t border-line px-5 py-4 md:px-8">
                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-surface-3 text-[11px] font-semibold uppercase text-ink-2" aria-hidden="true">{{ $m->channel === 'slack' ? 'Sl' : '@' }}</span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3"><span class="truncate text-[14.5px] font-semibold">{{ $m->subject }}</span><span class="shrink-0 text-[12.5px] text-ink-3" title="{{ $m->created_at }}">{{ $m->created_at->diffForHumans() }}</span></div>
                    <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-ink-3">{{ __('To') }} <span class="clock break-all text-ink-2">{{ $m->recipient }}</span><span class="rounded-full px-2 py-0.5 text-[12px] font-medium {{ $tone[$m->status] ?? 'bg-surface-3 text-ink-2' }}">{{ $words[$m->status] ?? $m->status }}</span>@if ($m->error)<span>{{ $m->error }}</span>@endif</p>
                    <p class="mt-1.5 whitespace-pre-line break-words text-[13.5px] text-ink-2">{{ $m->body }}</p>
                    @if ($m->lead)<a href="{{ route('leads.show', $m->lead) }}" class="inline-block py-2.5 text-[13px] text-accent hover:underline">Open lead</a>@endif
                </div>
            </li>
        @empty
            <li class="border-t border-line px-6 py-20 text-center"><p class="text-[15px] font-medium">No notifications {{ $channel ? 'on this channel' : 'yet' }}.</p></li>
        @endforelse
    </ul>
    <x-ui.pager :page="$messages" noun="alerts"/>
</div>
@endsection
