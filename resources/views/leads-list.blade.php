@extends('layouts.shell')
@section('title', 'Leads')

@php
    $hue = fn ($l) => crc32($l->fullName()) % 6;
    $initials = fn ($l) => strtoupper(mb_substr($l->first_name ?: $l->email, 0, 1).mb_substr($l->last_name ?? '', 0, 1));
    $tierDot = ['hot' => 'bg-late', 'warm' => 'bg-warn', 'cold' => 'bg-ink-3'];
    $needs = [\App\Models\Lead::STATUS_DEAD, \App\Models\Lead::STATUS_RETRYING, \App\Models\Lead::STATUS_HELD];
    $filtering = request()->hasAny(['q', 'status', 'tier', 'owner', 'source', 'sla', 'temperature', 'from', 'to']);
    $statusOptions = ['' => 'Any status ('.number_format($total).')', 'attention' => 'Needs attention ('.number_format($attention).')'];
    foreach (['synced' => 'In CRM', 'retrying' => 'Retrying', 'dead' => 'Needs attention', 'held' => 'Held: no consent', 'duplicate' => 'Duplicates', 'spam' => 'Spam'] as $k => $text) { $statusOptions[$k] = $text.' ('.number_format($counts[$k] ?? 0).')'; }
    $select = 'h-10 rounded-xl border border-line bg-surface px-3 text-[13.5px] text-ink-2 outline-none transition hover:border-line-strong focus:border-accent';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Leads</h1>
            <p class="mt-1 text-[14px] text-ink-2">{{ number_format($total) }} in total{!! $attention ? ', <a href="'.e(route('leads.list', ['status' => 'attention'])).'" class="font-medium text-warn hover:underline">'.e($attention).' need attention</a>' : '' !!}.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('contacts.index') }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">Contacts</a>
            <a href="{{ route('companies.index') }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">Companies</a>
            @if ($canExport && $leads->total() > 0)<a href="{{ route('leads.export', request()->query()) }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">Export</a>@endif
            @if ($canAct)
                <a href="{{ route('leads.import') }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">Import</a>
                <a href="{{ route('leads.create') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>Add lead</a>
            @endif
        </div>
    </header>

    @if ($unlinked ?? false)<p class="mx-5 mb-3 rounded-xl bg-warn-soft px-4 py-2.5 text-[13px] text-warn md:mx-8" role="note">Your login is not linked to a lead owner profile, so you only see leads you entered yourself. Ask an admin to link it under Owners.</p>@elseif ($accessRestricted ?? false)<p class="mx-5 mb-3 rounded-xl bg-surface-3 px-4 py-2.5 text-[13px] text-ink-2 md:mx-8" role="note">You see the leads assigned to you and the ones you entered. Managers and admins see all leads.</p>@endif

    <form method="get" action="{{ route('leads.list') }}" x-data="autoSubmit" class="flex flex-wrap items-center gap-2 px-5 pb-4 md:px-8">
        <div class="relative min-w-[220px] flex-1 md:max-w-xs">
            <svg viewBox="0 0 24 24" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" @input="type" @search="type" maxlength="100" value="{{ request('q') }}" placeholder="Search name, email or company" aria-label="Search leads" class="h-10 w-full rounded-xl border border-line bg-surface-2 ps-9 pe-3 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:border-accent focus:bg-surface">
        </div>
        <x-ui.pick name="status" label="Status" :value="request('status')" :options="$statusOptions"/>
        <x-ui.pick name="tier" label="Score band" :value="request('tier')" :options="['' => 'Any score band', 'hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold']"/>
        <x-ui.pick name="owner" label="Owner" :value="request('owner')" :options="collect(['' => 'Any owner', 'none' => 'Unassigned'])->union($owners->pluck('name', 'id')->all())->all()"/>
        <x-ui.pick name="source" label="Source" :value="request('source')" :options="collect(['' => 'Any source'])->union($sources->pluck('name', 'id')->all())->all()"/>
        <x-ui.pick name="sla" label="Reply status" :value="request('sla')" :options="['' => 'Any reply status', 'open' => 'Waiting for a reply', 'breached' => 'Missed the deadline']"/>
        <button class="sr-only" type="submit">Apply</button>
        @if ($filtering)<a href="{{ route('leads.list') }}" class="h-10 content-center rounded-xl px-3 text-[13.5px] font-medium text-ink-3 hover:text-ink">Clear</a>@endif
    </form>

    <div class="min-h-0 flex-1 overflow-y-auto border-t border-line">
        <div class="hidden items-center gap-x-4 border-b border-line px-5 py-2 text-[11.5px] font-medium uppercase tracking-wide text-ink-3 md:flex md:px-8" aria-hidden="true">
            <span class="size-10 shrink-0"></span><span class="min-w-0 flex-1">Lead and message</span><span class="hidden w-40 shrink-0 xl:block">Source</span><span class="hidden w-36 shrink-0 xl:block">Owner</span><span class="w-24 shrink-0">Temperature</span><span class="w-20 shrink-0 text-end">Received</span>
        </div>
        <ul role="list">
            @forelse ($leads as $l)
                <li class="rise flex items-stretch border-b border-line transition-colors hover:bg-surface-2" style="--i: {{ min($loop->index, 8) }}">
                    @if ($canExport)<label class="flex w-12 shrink-0 cursor-pointer items-center justify-center ps-5 md:ps-8"><input type="checkbox" name="ids[]" value="{{ $l->uuid }}" form="export-selected" class="size-4 accent-[var(--accent)]" aria-label="Select {{ $l->fullName() }} for export"></label>@endif
                    <a href="{{ route('leads.focus', $l->uuid) }}" class="group flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1 md:flex-nowrap py-3.5 pe-5 {{ $canExport ? 'ps-2' : 'ps-5 md:ps-8' }} md:pe-8">
                        <span class="av av-{{ $hue($l) }} grid size-10 shrink-0 place-items-center rounded-full text-[13px] font-semibold">{{ $initials($l) }}</span>
                        <span class="min-w-0 flex-1 basis-56">
                            <span class="flex items-center gap-2">
                                <span class="truncate text-[14.5px] font-semibold">{{ $l->fullName() }}</span>
                                @if (in_array($l->status, $needs, true))<span class="shrink-0 rounded-md bg-warn-soft px-1.5 py-0.5 text-[11px] font-medium text-warn">Needs attention</span>@endif
                                @if ($l->handover_at)<span class="shrink-0 rounded-md bg-late-soft px-1.5 py-0.5 text-[11px] font-medium text-late">Needs a person</span>@endif
                                @if ($l->awaitingFirstResponse())<span class="shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-medium {{ $l->sla_status === 'breached' ? 'bg-late-soft text-late' : 'bg-warn-soft text-warn' }}">{{ $l->sla_status === 'breached' ? 'Missed deadline' : 'Reply due in '.$l->first_response_due_at?->diffForHumans(null, true) }}</span>@endif
                                @if ($l->fast_track && $l->awaitingFirstResponse())<span class="shrink-0 rounded-md bg-warn-soft px-1.5 py-0.5 text-[11px] font-medium text-warn">Fast track</span>@elseif ($l->first_response_at)<span class="shrink-0 rounded-md bg-ok-soft px-1.5 py-0.5 text-[11px] font-medium text-ok">Answered</span>@endif
                            </span>
                            <span class="block truncate text-[13px] text-ink-3">{{ collect([$l->company, \Illuminate\Support\Str::limit(trim((string) $l->message), 70)])->filter()->implode(' · ') ?: 'No message' }}</span>
                            <span class="block truncate text-[12px] text-ink-3 xl:hidden">Owner: {{ $l->owner?->name ?? 'Unassigned' }} · {{ $l->source?->name ?? 'Direct' }}</span>
                        </span>
                        <span class="hidden w-40 shrink-0 truncate text-[13px] text-ink-2 xl:block">{{ $l->source?->name ?? 'Direct' }}</span>
                        <span class="hidden w-36 shrink-0 truncate text-[13px] text-ink-2 xl:block">{{ $l->owner?->name ?? 'Unassigned' }}</span>
                        <span class="flex w-24 shrink-0 items-center gap-2 text-[13px] text-ink-2"><span class="size-2 rounded-full {{ $tierDot[$l->tier] ?? 'bg-ink-3' }}"></span>{{ ucfirst((string) $l->tier) }}</span>
                        <span class="w-20 shrink-0 text-end text-[12.5px] text-ink-3">{{ $l->received_at?->diffForHumans(null, true, true) }} ago</span>
                    </a>
                </li>
            @empty
                <li class="px-6 py-20 text-center">
                    <p class="text-[15px] font-medium">{{ $filtering ? 'No leads match these filters.' : 'No leads yet.' }}</p>
                    <p class="mt-1 text-[13px] text-ink-3">{{ $filtering ? 'Try fewer filters.' : 'New leads appear here the moment they arrive.' }}</p>
                </li>
            @endforelse
        </ul>
        @if ($canExport && $leads->total() > 0)
            <form id="export-selected" method="get" action="{{ route('leads.export') }}" class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3 md:px-8">
                <input type="hidden" name="selected" value="1">
                <button type="submit" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">Export selected (CSV)</button>
                <span class="text-[12.5px] text-ink-3">Tick leads on the left. If none is ticked, nothing is exported. Up to 500 leads.</span>
            </form>
        @endif
        <x-ui.pager :page="$leads" noun="leads"/>
    </div>
</div>
@endsection
