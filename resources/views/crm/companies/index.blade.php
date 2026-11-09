@extends('layouts.shell')
@section('title', 'Companies')

@php $canAct = auth()->user()->canAct(); @endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Companies</h1>
            <p class="mt-1 text-[14px] text-ink-2">{{ number_format($total) }} {{ $total === 1 ? 'company' : 'companies' }}. Matched by name or web domain, so none is created twice.</p>
        </div>
        @if ($canAct)
            <a href="{{ route('companies.create') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>Add company</a>
        @endif
    </header>

    <form method="get" action="{{ route('companies.index') }}" class="flex flex-wrap items-center gap-2 px-5 pb-4 md:px-8">
        <div class="relative min-w-[220px] flex-1 md:max-w-xs">
            <svg viewBox="0 0 24 24" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Name, domain or industry" aria-label="Search companies" class="h-10 w-full rounded-xl border border-line bg-surface-2 ps-9 pe-3 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:border-accent focus:bg-surface">
        </div>
        <button class="sr-only" type="submit">Search</button>
        @if (request('q'))<a href="{{ route('companies.index') }}" class="h-10 content-center rounded-xl px-3 text-[13.5px] font-medium text-ink-3 hover:text-ink">Clear</a>@endif
    </form>

    <div class="min-h-0 flex-1 overflow-y-auto border-t border-line">
        <ul role="list">
            @forelse ($companies as $c)
                <li class="rise" style="--i: {{ min($loop->index, 8) }}">
                    <a href="{{ route('companies.show', $c) }}" class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-line px-5 py-3.5 transition-colors hover:bg-surface-2 md:px-8">
                        <span class="av av-{{ crc32($c->name) % 6 }} grid size-10 shrink-0 place-items-center rounded-xl text-[13px] font-semibold">{{ strtoupper(mb_substr($c->name, 0, 2)) }}</span>
                        <span class="min-w-0 flex-1 basis-56">
                            <span class="block truncate text-[14.5px] font-semibold">{{ $c->name }}</span>
                            <span class="block truncate text-[13px] text-ink-3">{{ $c->domain ?? 'No domain' }}</span>
                        </span>
                        <span class="hidden w-44 shrink-0 truncate text-[13px] text-ink-2 md:block">{{ $c->industry ?? '—' }}</span>
                        <span class="w-28 shrink-0 text-[13px] text-ink-2">{{ $c->contacts_count }} {{ $c->contacts_count === 1 ? 'contact' : 'contacts' }}</span>
                        <span class="hidden w-24 shrink-0 text-[13px] text-ink-2 sm:block">{{ $c->deals_count }} {{ $c->deals_count === 1 ? 'deal' : 'deals' }}</span>
                        <span class="hidden w-36 shrink-0 truncate text-[13px] text-ink-2 lg:block">{{ $c->owner?->name ?? 'Not assigned' }}</span>
                    </a>
                </li>
            @empty
                <li class="px-6 py-20 text-center">
                    <p class="text-[15px] font-medium">{{ $total === 0 ? 'No companies yet.' : 'No company matches.' }}</p>
                    <p class="mt-1 text-[13px] text-ink-3">{{ $total === 0 ? 'They appear when a lead with a company name is saved, or add one yourself.' : 'Try a different search.' }}</p>
                </li>
            @endforelse
        </ul>
        @if ($companies->hasPages())
            <div class="flex items-center justify-between px-5 py-4 text-[13px] md:px-8">
                @if ($companies->previousPageUrl())<a href="{{ $companies->previousPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Previous</a>@else<span></span>@endif
                <span class="text-ink-3">Page {{ $companies->currentPage() }} of {{ $companies->lastPage() }}</span>
                @if ($companies->nextPageUrl())<a href="{{ $companies->nextPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Next</a>@else<span></span>@endif
            </div>
        @endif
    </div>
</div>
@endsection
