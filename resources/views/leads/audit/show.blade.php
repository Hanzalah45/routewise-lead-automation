@extends('layouts.shell')
@section('title', __('How fast do you reply?'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $field = 'h-10 w-full rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition focus:border-accent';
    $label = 'mb-1 block text-[12.5px] font-medium text-ink-2';
    $main = 'h-10 rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]';
    $words = fn ($m) => \App\Services\Leads\ReplyAudit::words($m);
    $pct = fn ($n) => $result && $result['counted'] > 0 ? round($n * 100 / $result['counted']).'%' : '0%';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('leads.audit') }}" class="-my-3 inline-block py-3 text-[13px] text-ink-3 transition hover:text-ink"><span class="inline-block rtl:rotate-180" aria-hidden="true">&larr;</span> {{ __('Use a different file') }}</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('How fast do you reply?') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Based only on the dates in your file. Nothing was saved as a lead.') }}</p>
    </header>

    <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Columns') }}">
        <h2 class="{{ $h }}">{{ __('Which columns?') }}</h2>
        <form method="get" action="{{ route('leads.audit.show', $audit) }}" class="mt-4 grid max-w-3xl gap-3 sm:grid-cols-2">
            <div>
                <label class="{{ $label }}" for="received">{{ __('When the lead arrived') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                <select id="received" name="received" required class="{{ $field }}" @if (! $cols['received']) aria-invalid="true" @endif>
                    <option value="">{{ __('Choose a column') }}</option>
                    @foreach ($headers as $hd)<option value="{{ $hd }}" @selected($cols['received'] === $hd)>{{ $hd }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="{{ $label }}" for="replied">{{ __('When someone first replied') }}</label>
                <select id="replied" name="replied" class="{{ $field }}">
                    <option value="">{{ __('None: nobody replied, or not in the file') }}</option>
                    @foreach ($headers as $hd)<option value="{{ $hd }}" @selected($cols['replied'] === $hd)>{{ $hd }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="{{ $label }}" for="name">{{ __('Lead name (optional)') }}</label>
                <select id="name" name="name" class="{{ $field }}">
                    <option value="">{{ __('None') }}</option>
                    @foreach ($headers as $hd)<option value="{{ $hd }}" @selected($cols['name'] === $hd)>{{ $hd }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="{{ $label }}" for="value">{{ __('Value (optional)') }}</label>
                <select id="value" name="value" class="{{ $field }}">
                    <option value="">{{ __('None') }}</option>
                    @foreach ($headers as $hd)<option value="{{ $hd }}" @selected($cols['value'] === $hd)>{{ $hd }}</option>@endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="{{ $label }}" for="order">{{ __('A date like 03/04/2026 means') }}</label>
                <select id="order" name="order" class="{{ $field }} sm:max-w-xs">
                    <option value="day" @selected($dayFirst)>{{ __('3 April (day first)') }}</option>
                    <option value="month" @selected(! $dayFirst)>{{ __('March 4 (month first)') }}</option>
                </select>
            </div>
            <div class="sm:col-span-2"><button type="submit" class="h-10 rounded-xl border border-line px-5 text-[13.5px] font-medium transition hover:bg-surface-3">{{ __('Update the result') }}</button></div>
        </form>
        @if (! $cols['received'])<p class="mt-3 text-[13px] text-late" role="alert">Choose the column that says when each lead arrived. These are the columns in your file: {{ implode(', ', $headers) }}.</p>@endif
    </section>

    @if ($result)
        @if ($result['counted'] === 0)
            <p class="mx-5 mb-6 shrink-0 rounded-xl bg-late-soft px-4 py-3 text-[13.5px] text-late md:mx-8" role="alert"><b>{{ __('No row could be read.') }}</b> {{ __('The arrival column does not look like dates. Check the column, and the day-first or month-first choice above.') }}</p>
        @else
            <div class="grid shrink-0 gap-3 border-t border-line px-5 py-5 sm:grid-cols-2 xl:grid-cols-4 md:px-8">
                <x-ui.stat label="{{ __('Leads counted') }}" :note="$result['unreadable'] ? number_format($result['unreadable']).' row(s) skipped: no readable date, or a reply dated before the lead arrived' : null">{{ number_format($result['counted']) }}</x-ui.stat>
                <x-ui.stat label="{{ __('Typical wait for a first reply') }}" :note="$result['replied'] ? 'The middle of '.number_format($result['replied']).' replied leads' : null">{{ $result['median'] === null ? 'No replies' : $words($result['median']) }}</x-ui.stat>
                <x-ui.stat label="{{ __('Never replied') }}" :alert="$result['never'] > 0" :note="$pct($result['never']).' of leads counted'">{{ number_format($result['never']) }}</x-ui.stat>
                <x-ui.stat label="{{ __('Waited more than a day, or never replied') }}" :alert="$result['slow'] > 0" :note="$pct($result['slow']).' of leads counted'">{{ number_format($result['slow']) }}</x-ui.stat>
            </div>

            @if ($result['truncated'])
                <p class="mx-5 mb-4 shrink-0 rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-warn md:mx-8" role="status"><b>Only the first {{ number_format($result['total']) }} rows were read.</b> {{ __('The file has more. Split it and check the rest separately.') }}</p>
            @endif
            @if (! $result['hasReplyColumn'])
                <p class="mx-5 mb-4 shrink-0 rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-warn md:mx-8" role="status">{{ __('No reply column is chosen, so every lead counts as never replied. If your file has one, choose it above.') }}</p>
            @endif

            <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('How long people waited') }}">
                <h2 class="{{ $h }}">{{ __('How long people waited for a first reply') }}</h2>
                <ul class="mt-3 grid max-w-xl gap-2 text-[14px]" role="list">
                    @foreach (['5 minutes' => 'Within 5 minutes', '1 hour' => 'Within an hour', '1 day' => 'Within a day', 'later' => 'More than a day'] as $key => $text)
                        <li class="flex items-center gap-3"><span class="w-40 shrink-0 text-ink-2">{{ $text }}</span><span class="clock w-14 shrink-0 text-end font-medium">{{ number_format($result['buckets'][$key]) }}</span><span class="clock w-12 shrink-0 text-end text-ink-3">{{ $pct($result['buckets'][$key]) }}</span></li>
                    @endforeach
                    <li class="flex items-center gap-3"><span class="w-40 shrink-0 text-ink-2">{{ __('Never replied') }}</span><span class="clock w-14 shrink-0 text-end font-medium">{{ number_format($result['never']) }}</span><span class="clock w-12 shrink-0 text-end text-ink-3">{{ $pct($result['never']) }}</span></li>
                </ul>
            </section>

            @if ($result['hasValue'])
                <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Value of leads that waited') }}">
                    <h2 class="{{ $h }}">{{ __('Value of leads that waited more than a day or never got a reply') }}</h2>
                    <p class="clock mt-3 text-[26px] font-semibold tracking-tight">{{ number_format($result['valueWaiting'], 2) }}</p>
                    <p class="mt-1 max-w-2xl text-[13px] text-ink-3">The total of the values in your file for {{ number_format($result['waitingWithValue']) }} lead(s). It is not lost revenue: some of these may have been won anyway.@if ($result['waitingNoValue']) {{ number_format($result['waitingNoValue']) }} more waited but have no readable value, and are not in this total.@endif</p>
                </section>
            @endif

            @if ($result['longest'])
                <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Waited longest') }}">
                    <h2 class="{{ $h }}">No reply, or the slowest replies (first {{ count($result['longest']) }})</h2>
                    <ul class="mt-3 max-w-2xl divide-y divide-line text-[14px]" role="list">
                        @foreach ($result['longest'] as $w)
                            <li class="flex flex-wrap items-baseline gap-x-4 gap-y-0.5 py-2.5"><span class="min-w-0 flex-1 basis-40 truncate font-medium">{{ $w['name'] }}</span><span class="clock text-ink-2">{{ $w['replied'] ? 'replied after '.$words($w['minutes']) : 'no reply recorded' }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <p class="shrink-0 border-t border-line px-5 py-5 text-[13px] text-ink-3 md:px-8">{{ __('Evenings, nights and weekends are counted like any other time. The file is kept for a day so you can change the columns, then deleted.') }}</p>
        @endif
    @endif
</div>
@endsection
