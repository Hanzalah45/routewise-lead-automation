@extends('layouts.shell')
@section('title', 'Contacts')

@php
    $canAct = auth()->user()->canAct();
    $filtering = request()->hasAny(['q', 'owner']);
    $select = 'h-10 rounded-xl border border-line bg-surface px-3 text-[13.5px] text-ink-2 outline-none transition hover:border-line-strong focus:border-accent';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Contacts</h1>
            <p class="mt-1 text-[14px] text-ink-2">{{ number_format($total) }} {{ $total === 1 ? 'person' : 'people' }}. Leads that pass intake are saved here automatically.</p>
        </div>
        @if ($canAct)
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('contacts.import') }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">Import / export</a>
            <a href="{{ route('contacts.create') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>Add contact</a>
        </div>
        @endif
    </header>

    <form method="get" action="{{ route('contacts.index') }}" x-data="autoSubmit" class="flex flex-wrap items-center gap-2 px-5 pb-4 md:px-8">
        <div class="relative min-w-[220px] flex-1 md:max-w-xs">
            <svg viewBox="0 0 24 24" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Name, email, phone or company" aria-label="Search contacts" class="h-10 w-full rounded-xl border border-line bg-surface-2 ps-9 pe-3 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:border-accent focus:bg-surface">
        </div>
        <select name="owner" @change="submit" aria-label="Owner" class="{{ $select }}"><option value="">Any owner</option><option value="none" @selected(request('owner') === 'none')>Unassigned</option>@foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>
        <button class="sr-only" type="submit">Apply</button>
        @if ($filtering)<a href="{{ route('contacts.index') }}" class="h-10 content-center rounded-xl px-3 text-[13.5px] font-medium text-ink-3 hover:text-ink">Clear</a>@endif
    </form>

    <div class="min-h-0 flex-1 overflow-y-auto border-t border-line">
        <ul role="list">
            @forelse ($contacts as $c)
                <li class="rise" style="--i: {{ min($loop->index, 8) }}">
                    <a href="{{ route('contacts.show', $c) }}" class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-line px-5 py-3.5 transition-colors hover:bg-surface-2 md:px-8">
                        <span class="av av-{{ crc32($c->fullName()) % 6 }} grid size-10 shrink-0 place-items-center rounded-full text-[13px] font-semibold">{{ $c->initials() }}</span>
                        <span class="min-w-0 flex-1 basis-56">
                            <span class="block truncate text-[14.5px] font-semibold">{{ $c->fullName() }}</span>
                            <span class="block truncate text-[13px] text-ink-3">{{ collect([$c->email ?? 'No email', $c->job_title])->filter()->implode(' · ') }}</span>
                        </span>
                        <span class="hidden w-48 shrink-0 truncate text-[13px] text-ink-2 md:block">{{ $c->company?->name ?? 'No company' }}</span>
                        <span class="hidden w-36 shrink-0 truncate text-[13px] text-ink-2 lg:block">{{ $c->owner?->name ?? 'Not assigned' }}</span>
                        <span class="w-20 shrink-0 text-end text-[12.5px] text-ink-3">{{ $c->created_at->diffForHumans(null, true, true) }}</span>
                    </a>
                </li>
            @empty
                <li class="px-6 py-20 text-center">
                    <p class="text-[15px] font-medium">{{ $total === 0 ? 'No contacts yet.' : 'No contact matches.' }}</p>
                    <p class="mt-1 text-[13px] text-ink-3">{{ $total === 0 ? 'They appear here when a lead is saved, or add one yourself.' : 'Try a different search.' }}</p>
                </li>
            @endforelse
        </ul>
        @if ($contacts->hasPages())
            <div class="flex items-center justify-between px-5 py-4 text-[13px] md:px-8">
                @if ($contacts->previousPageUrl())<a href="{{ $contacts->previousPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Previous</a>@else<span></span>@endif
                <span class="text-ink-3">Page {{ $contacts->currentPage() }} of {{ $contacts->lastPage() }}</span>
                @if ($contacts->nextPageUrl())<a href="{{ $contacts->nextPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Next</a>@else<span></span>@endif
            </div>
        @endif
    </div>
</div>
@endsection
