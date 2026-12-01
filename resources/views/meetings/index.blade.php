@extends('layouts.shell')
@section('title', __('Meetings'))

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Meetings') }}</h1>
        <p class="mt-1 text-[14px] text-ink-2">Meetings planned with leads, in {{ $time->zone() }}. This is HizFlow's own list: nothing is written to Google or Outlook, and nobody is invited by it.</p>
    </header>

    <p class="px-5 pb-2 text-[13px] md:px-8"><a href="{{ route('calendar.month') }}" class="font-medium text-accent hover:underline">{{ __('See them in a month calendar') }}</a></p>
    <nav class="flex gap-1 overflow-x-auto px-5 pb-3 md:px-8" aria-label="{{ __('Meeting lists') }}">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('meetings.index', ['tab' => $key]) }}" class="inline-flex h-9 shrink-0 items-center gap-2 rounded-full px-3.5 text-[13.5px] font-medium transition {{ $tab === $key ? 'bg-accent-soft text-accent' : 'text-ink-2 hover:bg-surface-3' }}">{{ $label }}<span class="text-[12px] {{ $tab === $key ? 'opacity-70' : 'text-ink-3' }}">{{ $counts[$key] }}</span></a>
        @endforeach
    </nav>

    <div class="min-h-0 flex-1 overflow-y-auto border-t border-line">
        <ul role="list">
            @forelse ($rows as $m)
                @php $tone = ['scheduled' => 'bg-accent-soft text-accent', 'done' => 'bg-ok-soft text-ok', 'no_show' => 'bg-late-soft text-late', 'cancelled' => 'bg-surface-3 text-ink-2'][$m->status] ?? 'bg-surface-3 text-ink-2'; @endphp
                <li class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-line px-5 py-3.5 md:px-8">
                    <span class="w-44 shrink-0 text-[13.5px] font-medium">{{ $time->show($m->starts_at) }}<span class="block text-[12.5px] font-normal text-ink-3">to {{ $time->show($m->ends_at, 'H:i') }}</span></span>
                    <span class="min-w-0 flex-1 basis-56">
                        <span class="block truncate text-[14.5px] font-semibold">{{ $m->title }}</span>
                        <span class="block truncate text-[13px] text-ink-3"><a href="{{ route('leads.show', $m->lead) }}#meetings" class="hover:text-accent hover:underline">{{ $m->lead->fullName() }}</a>@if ($m->location) · {{ $m->location }}@endif @if ($m->outcome) · {{ $m->outcome }}@endif</span>
                    </span>
                    <span class="hidden w-36 shrink-0 truncate text-[13px] text-ink-2 md:block">{{ $m->owner?->name ?? 'Unassigned' }}</span>
                    <span class="shrink-0 rounded-full px-2.5 py-1 text-[12px] font-medium {{ $tone }}">{{ \App\Models\Meeting::STATUSES[$m->status] }}</span>
                    @can('act')
                        @if ($m->isOpen())
                            @if ($m->starts_at->isPast())
                                <form method="post" action="{{ route('meetings.close', $m) }}" class="flex w-full flex-wrap items-center gap-2 md:w-auto" x-data="busyForm" @submit="start" data-busy="Saving…">@csrf
                                    <label class="sr-only" for="mo-{{ $m->id }}">What happened (optional)</label>
                                    <input id="mo-{{ $m->id }}" name="outcome" maxlength="300" placeholder="What happened (optional)" class="h-9 w-44 rounded-lg border border-line bg-surface-2 px-3 text-[13px] outline-none focus:border-accent">
                                    <button type="submit" name="result" value="held" class="h-9 rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('It was held') }}</button>
                                    <button type="submit" name="result" value="no_show" class="h-9 rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('No-show') }}</button>
                                </form>
                            @else
                                <x-ui.confirm-delete :action="route('meetings.cancel', $m)" method="POST" message="{{ __('This meeting will be cancelled. Nobody is notified.') }}" label="{{ __('Cancel meeting') }}" confirm="{{ __('Yes, cancel it') }}"/>
                            @endif
                        @endif
                    @endcan
                    <a href="{{ route('meetings.ics', $m) }}" class="shrink-0 text-[13px] font-medium text-ink-3 hover:text-ink">{{ __('Add to calendar') }}</a>
                </li>
            @empty
                <li class="px-6 py-20 text-center"><p class="text-[15px] font-medium">{{ $tab === 'close' ? 'Every past meeting has an outcome.' : 'No meetings here.' }}</p>@if ($tab !== 'close')<p class="mt-1 text-[13px] text-ink-3">{{ __('Plan a meeting from a lead\'s page, under "Meetings, follow-ups and CRM".') }}</p>@endif</li>
            @endforelse
        </ul>
        <x-ui.pager :page="$rows" noun="meetings"/>
        <p class="px-5 py-4 text-[12.5px] text-ink-3 md:px-8">{{ __('A meeting past its end that still says Scheduled is listed under "Needs an outcome", and stays there until someone records what happened. Meetings are not synced with Google or Outlook calendars; use "Add to calendar" on a row.') }}</p>
    </div>
</div>
@endsection
