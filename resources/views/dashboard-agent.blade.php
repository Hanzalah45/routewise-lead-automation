@extends('layouts.shell')
@section('title', __('Dashboard'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $own = $owner->id === $mineId;
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="flex shrink-0 flex-wrap items-end justify-between gap-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ $own ? __('My work') : $owner->name }}</h1>
            <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ $own ? __('Who is waiting for you, what is due, and how fast you have been.') : __('Who is waiting for this person, what is due, and how fast they have been.') }}</p>
        </div>
        <a href="{{ $own ? route('today') : route('dashboard', ['view' => 'overview']) }}" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ $own ? __('Today') : __('Overview') }}</a>
    </header>

    @include('partials.dashboard-tabs', ['on' => $own ? 'mine' : ''])

    <div class="grid shrink-0 gap-3 border-t border-line px-5 py-5 sm:grid-cols-2 xl:grid-cols-4 md:px-8">
        <x-ui.stat :label="__('Waiting for a first reply')">{{ number_format($stats['waiting']) }}</x-ui.stat>
        <x-ui.stat :label="__('Overdue now')" :alert="$stats['overdue'] > 0">{{ number_format($stats['overdue']) }}</x-ui.stat>
        <x-ui.stat :label="__('Within deadline')" :note="__('Last 14 days')">{{ $speed['met_pct'] === null ? '—' : $speed['met_pct'].'%' }}</x-ui.stat>
        <x-ui.stat :label="__('Median first contact')" :note="__('Last 14 days')">{{ \App\Services\Engage\SlaMetrics::human($speed['median_seconds']) }}</x-ui.stat>
        <x-ui.stat :label="__('Leads given, 14 days')">{{ number_format($stats['given']) }}</x-ui.stat>
        <x-ui.stat :label="__('Late follow-ups')" :alert="$stats['late_follow_ups'] > 0">{{ number_format($stats['late_follow_ups']) }}</x-ui.stat>
        <x-ui.stat :label="__('Open deals')">{{ number_format($stats['open_deals']) }}</x-ui.stat>
        <x-ui.stat :label="__('Won, 30 days')">{{ number_format($stats['won']) }}</x-ui.stat>
    </div>

    <div class="grid shrink-0 border-t border-line xl:grid-cols-[1.7fr_1fr]">
        <section class="min-w-0 px-5 py-6 md:px-8 xl:border-e xl:border-line">
            <h2 class="{{ $h }}">{{ __('Enquiries and first replies') }}</h2>
            <p class="mt-1 mb-4 text-[12.5px] text-ink-3">{{ __('Per day, last 14 days') }}</p>
            <x-chart.columns :labels="$days->labels()" :short="$days->labels('j M')" :summary="__('Enquiries received and first replies sent per day for the last 14 days')"
                :empty="__('No leads arrived in these 14 days.')"
                :series="[['name' => __('Received'), 'color' => 'bg-chart-1', 'values' => $given_per_day], ['name' => __('First replies'), 'color' => 'bg-chart-3', 'values' => $answered_per_day]]"/>
        </section>
        <section class="min-w-0 border-t border-line px-5 py-6 md:px-8 xl:border-t-0 xl:px-6">
            <h2 class="{{ $h }}">{{ __('Tier mix') }}</h2>
            <p class="mt-1 mb-4 text-[12.5px] text-ink-3">{{ __('Last 14 days') }}</p>
            <x-chart.bars :rows="$tiers"/>
        </section>
    </div>

    <div class="grid shrink-0 border-t border-line xl:grid-cols-3">
        <section class="min-w-0 xl:border-e xl:border-line">
            <div class="px-5 pt-5 pb-2 md:px-8"><h2 class="{{ $h }}">{{ __('Waiting for a first reply') }}</h2></div>
            <ul role="list">
                @forelse ($queue as $lead)
                    <li class="border-t border-line"><a href="{{ route('leads.show', $lead) }}" class="flex items-center justify-between gap-3 px-5 py-3 transition hover:bg-surface-2 md:px-8">
                        <span class="min-w-0 truncate text-[14px] font-medium">{{ $lead->fullName() }}</span>
                        @php($late = $lead->sla_status === 'breached' || $lead->first_response_due_at?->isPast())
                        <span class="clock shrink-0 text-[12.5px] {{ $late ? 'font-semibold text-late' : 'text-ink-3' }}">{{ $lead->first_response_due_at?->diffForHumans() ?? ($late ? __('Overdue') : '—') }}</span>
                    </a></li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('Nobody is waiting.') }}</li>
                @endforelse
            </ul>
        </section>
        <section class="min-w-0 border-t border-line xl:border-e xl:border-t-0">
            <div class="px-5 pt-5 pb-2 md:px-8 xl:px-6"><h2 class="{{ $h }}">{{ __('Follow-ups') }}</h2></div>
            <ul role="list">
                @forelse ($follow_ups as $f)
                    <li class="border-t border-line"><a href="{{ route('leads.show', $f->lead) }}" class="flex items-center justify-between gap-3 px-5 py-3 transition hover:bg-surface-2 md:px-8 xl:px-6">
                        <span class="min-w-0"><span class="block truncate text-[14px] font-medium">{{ $f->lead->fullName() }}</span><span class="block truncate text-[12.5px] text-ink-3">{{ __(\App\Models\FollowUp::KINDS[$f->kind] ?? $f->kind) }}</span></span>
                        <span class="clock shrink-0 text-[12.5px] {{ $f->due_at->isPast() ? 'font-semibold text-late' : 'text-ink-3' }}">{{ $f->due_at->diffForHumans() }}</span>
                    </a></li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('Nothing is planned.') }}</li>
                @endforelse
            </ul>
        </section>
        <section class="min-w-0 border-t border-line xl:border-t-0">
            <div class="px-5 pt-5 pb-2 md:px-8 xl:px-6"><h2 class="{{ $h }}">{{ __('Next meetings') }}</h2></div>
            <ul role="list">
                @forelse ($meetings as $m)
                    <li class="border-t border-line"><a href="{{ route('leads.show', $m->lead) }}" class="block px-5 py-3 transition hover:bg-surface-2 md:px-8 xl:px-6">
                        <span class="block truncate text-[14px] font-medium">{{ $m->title }}</span>
                        <span class="block truncate text-[12.5px] text-ink-3">{{ $m->lead->fullName() }} · {{ app(\App\Support\WorkspaceTime::class)->show($m->starts_at) }}</span>
                    </a></li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('No meetings yet.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
@endsection
