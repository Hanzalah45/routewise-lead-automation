@extends('layouts.shell')
@section('title', 'Leads')

@php
    $hue = fn ($l) => crc32($l->fullName()) % 6;
    $initials = fn ($l) => strtoupper(mb_substr($l->first_name ?: $l->email, 0, 1).mb_substr($l->last_name ?? '', 0, 1));
    $tierDot = ['hot' => 'bg-late', 'warm' => 'bg-warn', 'cold' => 'bg-ink-3'];
    $needs = [\App\Models\Lead::STATUS_DEAD, \App\Models\Lead::STATUS_RETRYING, \App\Models\Lead::STATUS_HELD];
    $filtering = request()->hasAny(['q', 'status', 'tier', 'owner', 'source', 'sla']);
    $select = 'h-10 rounded-xl border border-line bg-surface px-3 text-[13.5px] text-ink-2 outline-none transition hover:border-line-strong focus:border-accent';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Leads</h1>
            <p class="mt-1 text-[14px] text-ink-2">{{ number_format($total) }} in total
            @if ($attention), <a href="{{ route('leads.list', ['status' => 'attention']) }}" class="font-medium text-warn hover:underline">{{ $attention }} need attention</a>@endif.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($canExport)<a href="{{ route('leads.export', request()->query()) }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">Export</a>@endif
            @if ($canAct)
                <a href="{{ route('leads.import') }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">Import</a>
                <a href="{{ route('leads.create') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>Add lead</a>
            @endif
        </div>
    </header>

    <form method="get" action="{{ route('leads.list') }}" x-data="autoSubmit" class="flex flex-wrap items-center gap-2 px-5 pb-4 md:px-8">
        <div class="relative min-w-[220px] flex-1 md:max-w-xs">
            <svg viewBox="0 0 24 24" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name, email or company" aria-label="Search leads" class="h-10 w-full rounded-xl border border-line bg-surface-2 ps-9 pe-3 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:border-accent focus:bg-surface">
        </div>
        <select name="tier" @change="submit" aria-label="Temperature" class="{{ $select }}"><option value="">Any temperature</option>@foreach (['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold'] as $k => $l)<option value="{{ $k }}" @selected(request('tier') === $k)>{{ $l }}</option>@endforeach</select>
        <select name="owner" @change="submit" aria-label="Owner" class="{{ $select }}"><option value="">Any owner</option><option value="none" @selected(request('owner') === 'none')>Unassigned</option>@foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) request('owner') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>
        <select name="source" @change="submit" aria-label="Source" class="{{ $select }}"><option value="">Any source</option>@foreach ($sources as $s)<option value="{{ $s->id }}" @selected((string) request('source') === (string) $s->id)>{{ $s->name }}</option>@endforeach</select>
        <select name="sla" @change="submit" aria-label="Reply" class="{{ $select }}"><option value="">Any reply status</option><option value="open" @selected(request('sla') === 'open')>Waiting for a reply</option><option value="breached" @selected(request('sla') === 'breached')>Missed the deadline</option></select>
        <button class="sr-only" type="submit">Apply</button>
        @if ($filtering)<a href="{{ route('leads.list') }}" class="h-10 content-center rounded-xl px-3 text-[13.5px] font-medium text-ink-3 hover:text-ink">Clear</a>@endif
    </form>

    <div class="min-h-0 flex-1 overflow-y-auto border-t border-line">
        <div class="hidden items-center gap-x-4 border-b border-line px-5 py-2 text-[11.5px] font-medium uppercase tracking-wide text-ink-3 md:flex md:px-8" aria-hidden="true">
            <span class="size-10 shrink-0"></span><span class="min-w-0 flex-1">Lead and message</span><span class="hidden w-40 shrink-0 lg:block">Source</span><span class="w-36 shrink-0">Owner</span><span class="w-24 shrink-0">Temperature</span><span class="w-20 shrink-0 text-end">Received</span>
        </div>
        <ul role="list">
            @forelse ($leads as $l)
                <li class="rise" style="--i: {{ min($loop->index, 8) }}">
                    <a href="{{ route('leads.focus', $l->uuid) }}" class="group flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-line px-5 py-3.5 transition-colors hover:bg-surface-2 md:px-8">
                        <span class="av av-{{ $hue($l) }} grid size-10 shrink-0 place-items-center rounded-full text-[13px] font-semibold">{{ $initials($l) }}</span>
                        <span class="min-w-0 flex-1 basis-56">
                            <span class="flex items-center gap-2">
                                <span class="truncate text-[14.5px] font-semibold">{{ $l->fullName() }}</span>
                                @if (in_array($l->status, $needs, true))<span class="shrink-0 rounded-md bg-warn-soft px-1.5 py-0.5 text-[11px] font-medium text-warn">Needs attention</span>@endif
                            </span>
                            <span class="block truncate text-[13px] text-ink-3">{{ collect([$l->company, \Illuminate\Support\Str::limit(trim((string) $l->message), 70)])->filter()->implode(' · ') ?: 'No message' }}</span>
                        </span>
                        <span class="hidden w-40 shrink-0 truncate text-[13px] text-ink-2 lg:block">{{ $l->source?->name ?? 'Direct' }}</span>
                        <span class="hidden w-36 shrink-0 truncate text-[13px] text-ink-2 md:block">{{ $l->owner?->name ?? 'Not assigned' }}</span>
                        <span class="flex w-24 shrink-0 items-center gap-2 text-[13px] text-ink-2"><span class="size-2 rounded-full {{ $tierDot[$l->tier] ?? 'bg-ink-3' }}"></span>{{ ucfirst((string) $l->tier) }}</span>
                        <span class="w-20 shrink-0 text-end text-[12.5px] text-ink-3">{{ $l->received_at?->diffForHumans(null, true, true) }} ago</span>
                    </a>
                </li>
            @empty
                <li class="px-6 py-20 text-center">
                    <p class="text-[15px] font-medium">{{ $filtering ? 'No lead matches these filters.' : 'No leads yet.' }}</p>
                    <p class="mt-1 text-[13px] text-ink-3">{{ $filtering ? 'Try fewer filters.' : 'New leads appear here the moment they arrive.' }}</p>
                </li>
            @endforelse
        </ul>
        @if ($leads->hasPages())
            <div class="flex items-center justify-between px-5 py-4 text-[13px] md:px-8">
                @if ($leads->previousPageUrl())<a href="{{ $leads->previousPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Newer</a>@else<span></span>@endif
                <span class="text-ink-3">Page {{ $leads->currentPage() }} of {{ $leads->lastPage() }}</span>
                @if ($leads->nextPageUrl())<a href="{{ $leads->nextPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Older</a>@else<span></span>@endif
            </div>
        @endif
    </div>
</div>
@endsection
