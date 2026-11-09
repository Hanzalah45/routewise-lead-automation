@extends('layouts.shell')
@section('title', 'Meetings')

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Meetings</h1>
        <p class="mt-1 text-[14px] text-ink-2">Meetings planned with leads, in {{ $time->zone() }}. This is Routewise's own list: nothing is written to Google or Outlook, and nobody is invited by it.</p>
    </header>

    <nav class="flex gap-1 overflow-x-auto px-5 pb-3 md:px-8" aria-label="Meeting lists">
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
                    <span class="hidden w-36 shrink-0 truncate text-[13px] text-ink-2 md:block">{{ $m->owner?->name ?? 'No owner' }}</span>
                    <span class="shrink-0 rounded-full px-2.5 py-1 text-[12px] font-medium {{ $tone }}">{{ \App\Models\Meeting::STATUSES[$m->status] }}</span>
                    <a href="{{ route('meetings.ics', $m) }}" class="shrink-0 text-[13px] font-medium text-ink-3 hover:text-ink">.ics</a>
                </li>
            @empty
                <li class="px-6 py-20 text-center"><p class="text-[15px] font-medium">{{ $tab === 'close' ? 'Every past meeting has an outcome.' : 'No meetings here.' }}</p></li>
            @endforelse
        </ul>
        @if ($rows->hasPages())
            <div class="flex items-center justify-between px-5 py-4 text-[13px] md:px-8">
                @if ($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Previous</a>@else<span></span>@endif
                <span class="text-ink-3">Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>
                @if ($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Next</a>@else<span></span>@endif
            </div>
        @endif
        <p class="px-5 py-4 text-[12.5px] text-ink-3 md:px-8">A meeting past its end that still says Scheduled is listed under "Needs an outcome", so a held meeting or a no-show is never left unrecorded. Syncing with Google or Microsoft calendars is not built.</p>
    </div>
</div>
@endsection
