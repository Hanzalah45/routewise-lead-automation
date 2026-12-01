@extends('layouts.shell')
@section('title', __('Calendar'))

@php
    $weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $selectedKey = $selected->toDateString();
    $picked = $days[$selectedKey] ?? [];
    $link = 'inline-flex h-10 items-center rounded-xl border border-line-strong px-3.5 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Calendar') }}</h1>
            <p class="mt-1 max-w-2xl text-[14px] text-ink-2">Meetings and planned follow-ups, in {{ $zone }}. This shows what is already on your lists; nothing is changed from here.</p>
        </div>
        <nav class="flex items-center gap-2" aria-label="{{ __('Month') }}">
            <a href="{{ route('calendar.month', ['month' => $prev]) }}" class="{{ $link }}" aria-label="Previous month"><span class="rtl:hidden">‹</span><span class="hidden rtl:inline">›</span></a>
            <h2 class="min-w-36 text-center text-[16px] font-semibold" aria-live="polite">{{ $month->format('F Y') }}</h2>
            <a href="{{ route('calendar.month', ['month' => $next]) }}" class="{{ $link }}" aria-label="Next month"><span class="rtl:hidden">›</span><span class="hidden rtl:inline">‹</span></a>
            <a href="{{ route('calendar.month') }}" class="{{ $link }}">{{ __('Today') }}</a>
        </nav>
    </header>

    @if ($capped)<p class="mx-5 mb-3 max-w-2xl rounded-xl bg-warn-soft px-4 py-2.5 text-[13px] text-warn md:mx-8" role="note">This month has more than {{ number_format(\App\Http\Controllers\MonthCalendarController::MAX_ITEMS) }} items, so some are not shown here. The Meetings and Follow-ups lists show everything.</p>@endif

    <div class="border-t border-line px-2 py-3 md:px-8">
        <div class="grid grid-cols-7 gap-px overflow-hidden rounded-2xl border border-line bg-line" role="grid" aria-label="{{ $month->format('F Y') }}">
            @foreach ($weekdays as $d)<div role="columnheader" class="bg-surface-2 px-2 py-2 text-center text-[11.5px] font-medium uppercase tracking-wide text-ink-3">{{ $d }}</div>@endforeach
            @for ($day = $gridStart->copy(); $day->lte($gridEnd); $day->addDay())
                @php
                    $key = $day->toDateString();
                    $items = $days[$key] ?? [];
                    $inMonth = $day->month === $month->month;
                    $isToday = $day->isSameDay($today);
                    $isPicked = $key === $selectedKey;
                @endphp
                <a role="gridcell" href="{{ route('calendar.month', ['month' => $month->format('Y-m'), 'day' => $key]) }}" aria-label="{{ $day->format('j F') }}, {{ count($items) }} {{ count($items) === 1 ? 'item' : 'items' }}" @if ($isPicked) aria-current="date" @endif
                   class="flex min-h-[4.5rem] flex-col gap-1 p-1.5 transition hover:bg-surface-2 md:min-h-[7rem] md:p-2 {{ $inMonth ? 'bg-surface' : 'bg-surface-2' }} {{ $isPicked ? 'outline outline-2 -outline-offset-2 outline-[var(--accent)]' : '' }}">
                    <span class="grid size-6 place-items-center rounded-full text-[12.5px] font-medium {{ $isToday ? 'bg-accent text-accent-ink' : ($inMonth ? 'text-ink' : 'text-ink-3') }}">{{ $day->day }}</span>
                    @foreach (array_slice($items, 0, 3) as $it)
                        <span class="hidden truncate rounded-md px-1.5 py-0.5 text-[11.5px] md:block {{ $it['kind'] === 'meeting' ? 'bg-accent-soft text-accent' : (($it['late'] ?? false) ? 'bg-late-soft text-late' : 'bg-surface-3 text-ink-2') }}">{{ $it['at']->format('H:i') }} {{ $it['title'] }}</span>
                    @endforeach
                    @if (count($items) > 3)<span class="hidden text-[11.5px] text-ink-3 md:block">+{{ count($items) - 3 }} more</span>@endif
                    @if ($items)<span class="mt-auto flex gap-0.5 md:hidden" aria-hidden="true">@foreach (array_slice($items, 0, 4) as $it)<span class="size-1.5 rounded-full {{ $it['kind'] === 'meeting' ? 'bg-accent' : 'bg-ink-3' }}"></span>@endforeach</span>@endif
                </a>
            @endfor
        </div>
        <p class="mt-2 flex flex-wrap gap-x-4 text-[12px] text-ink-3"><span><span class="me-1 inline-block size-2 rounded-full bg-accent"></span>{{ __('Meeting') }}</span><span><span class="me-1 inline-block size-2 rounded-full bg-ink-3"></span>{{ __('Follow-up') }}</span><span><span class="me-1 inline-block size-2 rounded-full bg-late"></span>{{ __('Follow-up that is overdue') }}</span></p>
    </div>

    <section class="border-t border-line" aria-label="{{ $selected->format('l j F') }}">
        <h2 class="px-5 pt-5 pb-2 text-[12px] font-medium uppercase tracking-[.08em] text-ink-3 md:px-8">{{ $selected->format('l j F') }}{{ $selected->isSameDay($today) ? ' (today)' : '' }}</h2>
        <ul role="list">
            @forelse ($picked as $it)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line px-5 py-3 md:px-8">
                    <span class="w-14 shrink-0 text-[13.5px] font-medium">{{ $it['at']->format('H:i') }}</span>
                    <span class="min-w-0 flex-1 basis-48">
                        <span class="block truncate text-[14.5px] font-semibold">{{ $it['title'] }}</span>
                        <span class="block truncate text-[13px] text-ink-3">@if ($it['url'])<a href="{{ $it['url'] }}" class="hover:text-accent hover:underline">{{ $it['who'] }}</a>@else{{ $it['who'] }}@endif</span>
                    </span>
                    <span class="shrink-0 rounded-full px-2.5 py-1 text-[12px] font-medium {{ $it['kind'] === 'meeting' ? 'bg-accent-soft text-accent' : (($it['late'] ?? false) ? 'bg-late-soft text-late' : 'bg-surface-3 text-ink-2') }}">{{ $it['kind'] === 'meeting' ? 'Meeting' : (($it['late'] ?? false) ? 'Follow-up, overdue' : 'Follow-up') }}</span>
                </li>
            @empty
                <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('Nothing planned for this day.') }}</li>
            @endforelse
        </ul>
        <p class="px-5 py-4 text-[12.5px] text-ink-3 md:px-8"><a href="{{ route('meetings.index') }}" class="hover:text-accent hover:underline">{{ __('All meetings') }}</a> · <a href="{{ route('followups.index') }}" class="hover:text-accent hover:underline">{{ __('All follow-ups') }}</a></p>
    </section>
</div>
@endsection
