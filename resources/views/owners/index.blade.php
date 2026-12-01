@extends('layouts.shell')
@section('title', __('Lead owners'))

@php
    $admin = auth()->user()->isAdmin();
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Lead owners') }}</h1>
            <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('The people new leads are given to. HizFlow picks by country, then by customer type, then the person with the fewest leads today.') }} <a href="{{ route('assignment.show') }}" class="underline">{{ __('See how and try it') }}</a>.</p>
            <p class="mt-1 max-w-2xl text-[13px] text-ink-3">{{ __('A lead owner is not the same as someone who can sign in. Who can sign in, and what they may do, is on') }} <a href="{{ route('members.index') }}" class="underline">{{ __('People and roles') }}</a>; link a lead owner to a login here if the same person does both.</p>
        </div>
        @if ($admin)
            <a href="{{ route('owners.create') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>Add lead owner</a>
        @endif
    </header>

    @unless ($admin)<p class="mx-5 mb-3 rounded-xl bg-surface-3 px-4 py-2.5 text-[13px] text-ink-2 md:mx-8" role="note">{{ __('Read-only. Only admins can add or change owners.') }}</p>@endunless

    @can('review')
        @foreach ($paused as $po)
            @if (($held[$po->id] ?? 0) > 0)
                <div class="mx-5 mb-3 flex flex-wrap items-center gap-3 rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-warn md:mx-8" role="alert">
                    <p class="min-w-0 flex-1"><b>{{ $po->name }}</b> is {{ $po->active ? 'away until '.app(\App\Support\WorkspaceTime::class)->show($po->away_until, 'j M, H:i') : 'paused' }} and still has <b>{{ $held[$po->id] }}</b> {{ $held[$po->id] === 1 ? 'lead' : 'leads' }} assigned. {{ $po->active ? 'Nobody is answering these while they are away.' : 'A paused owner is not receiving new leads or answering these.' }}</p>
                    <form method="post" action="{{ route('owners.handover', $po) }}" class="flex items-center gap-2" x-data="confirmForm" @submit="ask" data-confirm="Move all of {{ $po->name }}'s open leads and planned meetings to the person you chose? This cannot be undone.">@csrf
                        <label class="sr-only" for="to-{{ $po->id }}">Hand over to</label>
                        <select id="to-{{ $po->id }}" name="to" required class="h-9 rounded-lg border border-line bg-surface px-2 text-[13px] text-ink"><option value="" selected>{{ __('Choose who takes them…') }}</option><option value="none">{{ __('Nobody (unassigned)') }}</option>@foreach ($assignable as $ao)<option value="{{ $ao->id }}">{{ $ao->name }}</option>@endforeach</select>
                        <button type="submit" class="h-9 rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Hand over') }}</button>
                    </form>
                </div>
            @endif
        @endforeach
    @endcan

    <form method="post" action="{{ route('owners.catchall') }}" novalidate class="mx-5 mb-4 flex flex-wrap items-end gap-3 rounded-2xl border border-line bg-surface-2 p-4 md:mx-8" x-data="busyForm" @submit="start" data-busy="Saving…">@csrf @method('PUT')
        <div class="min-w-0 flex-1 basis-72">
            <label for="catch_all" class="block text-[13px] font-medium text-ink-2">{{ __('If nobody is available, give the lead to') }}</label>
            <p id="catch_all-hint" class="mt-0.5 text-[12.5px] text-ink-3">{{ __('Used when nobody covers the country, or everyone is away, paused or full. Leave it empty and the lead stays unassigned. Either way the manager address is told.') }}</p>
            @error('owner_id')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror
            @if ($catchAllNote)<p class="mt-1.5 rounded-lg bg-warn-soft px-3 py-1.5 text-[12.5px] font-medium text-warn" role="alert">{{ $catchAllNote }}</p>@endif
        </div>
        <select id="catch_all" name="owner_id" aria-describedby="catch_all-hint" @disabled(! $admin) class="h-11 w-full rounded-xl border border-line bg-surface px-3 text-[14.5px] outline-none transition focus:border-accent focus-visible:ring-2 focus-visible:ring-accent/30 disabled:cursor-not-allowed disabled:opacity-60 sm:w-56">
            <option value="">{{ __('Nobody (leave unassigned)') }}</option>
            @foreach ($assignable as $ao)<option value="{{ $ao->id }}" @selected((int) old('owner_id', $catchAll) === $ao->id)>{{ $ao->name }}</option>@endforeach
        </select>
        @if ($admin)<button type="submit" class="{{ $btn }} h-11 w-full justify-center sm:w-auto">{{ __('Save') }}</button>@endif
    </form>

    <div class="min-h-0 flex-1 overflow-y-auto border-t border-line">
        <div class="hidden items-center gap-x-4 border-b border-line px-5 py-2 text-[12px] font-medium uppercase tracking-wide text-ink-3 md:flex md:px-8" aria-hidden="true">
            <span class="min-w-0 flex-1">{{ __('Owner') }}</span><span class="hidden w-40 shrink-0 lg:block">{{ __('Regions') }}</span><span class="hidden w-32 shrink-0 lg:block">{{ __('Segments') }}</span><span class="w-44 shrink-0">{{ __('Leads today (limit)') }}</span><span class="w-28 shrink-0 text-end">{{ __('Last 7 days') }}</span>@if ($admin)<span class="w-16 shrink-0"></span>@endif
        </div>
        <ul role="list">
            @forelse ($owners as $o)
                @php($t = $today[$o->id] ?? 0)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line px-5 py-3.5 md:px-8 {{ $o->active ? '' : 'opacity-60' }}">
                    <span class="av av-{{ crc32($o->name) % 6 }} grid size-10 shrink-0 place-items-center rounded-full text-[13px] font-semibold">{{ $o->initials() }}</span>
                    <span class="min-w-0 flex-1 basis-48">
                        <span class="flex items-center gap-2"><span class="truncate text-[14.5px] font-semibold">{{ $o->name }}</span>@unless ($o->active)<span class="shrink-0 rounded-md bg-surface-3 px-1.5 py-0.5 text-[12px] font-medium text-ink-2">{{ __('Paused') }}</span>@endunless @if ($o->active && $o->isAway())<span class="shrink-0 rounded-md bg-warn-soft px-1.5 py-0.5 text-[12px] font-medium text-warn">Away until {{ app(\App\Support\WorkspaceTime::class)->show($o->away_until, 'j M, H:i') }}</span>@endif @if (! $o->user_id)<span class="shrink-0 rounded-md bg-surface-3 px-1.5 py-0.5 text-[12px] font-medium text-ink-2" title="{{ __('This person has no login linked. Alerts reach their email only, and they cannot see their own leads in HizFlow. Link a login with Edit.') }}">{{ __('No login linked') }}</span>@endif</span>
                        <span class="block truncate text-[13px] text-ink-3">{{ $o->email }}</span>
                    </span>
                    <span class="hidden w-40 shrink-0 flex-wrap gap-1 lg:flex">@forelse ($o->regionList() as $r)<span title="{{ $r }}" class="rounded-md bg-surface-3 px-1.5 py-0.5 text-[12px] font-medium text-ink-2">{{ \App\Support\Countries::all()[$r] ?? $r }}</span>@empty<span class="text-[13px] text-ink-3">{{ __('Anywhere') }}</span>@endforelse</span>
                    <span class="hidden w-32 shrink-0 flex-wrap gap-1 lg:flex">@php($segs = $o->segmentList())@if (count($segs) === 1)<span class="rounded-md bg-surface-3 px-1.5 py-0.5 text-[12px] font-medium text-ink-2">{{ ['smb' => 'Small and mid-size', 'enterprise' => 'Large'][$segs[0]] ?? $segs[0] }}</span>@else<span class="text-[13px] text-ink-3">{{ __('Any customer type') }}</span>@endif</span>
                    <span class="w-44 shrink-0">
                        <span class="flex items-center justify-between text-[12.5px]"><span class="clock font-medium {{ $t >= $o->capacity_per_day ? 'text-late' : 'text-ink' }}">{{ $t }} of {{ $o->capacity_per_day }}</span>@if ($t >= $o->capacity_per_day)<span class="text-[12px] text-late">{{ __('full') }}</span>@endif</span>
                        <span class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-surface-3"><span class="block h-full rounded-full {{ $t >= $o->capacity_per_day ? 'bg-late' : 'bg-accent' }}" style="width: {{ min(100, $t / max(1, $o->capacity_per_day) * 100) }}%"></span></span>
                    </span>
                    <span class="w-28 shrink-0 text-end text-[13px] text-ink-2">{{ $week[$o->id] ?? 0 }} <span class="text-ink-3">({{ $hot[$o->id] ?? 0 }} hot)</span></span>
                    @if ($admin)<a href="{{ route('owners.edit', $o) }}" class="{{ $btn }} w-16 shrink-0 justify-center" aria-label="Edit {{ $o->name }}">Edit</a>@endif
                </li>
            @empty
                <li class="px-6 py-20 text-center"><p class="text-[15px] font-medium">{{ __('No owners yet.') }}</p><p class="mt-1 text-[13px] text-ink-3">{{ __('Add the people leads can be routed to.') }}</p></li>
            @endforelse
        </ul>
        <x-ui.pager :page="$owners" noun="owners"/>
        <p class="px-5 py-4 text-[12.5px] text-ink-3 md:px-8">{{ __('An owner with no countries covers anywhere and is used when nobody covers the lead\'s country. Customer type is') }} <b>{{ __('Large') }}</b> {{ __('(hot leads and senior job titles) or') }} <b>{{ __('Small and mid-size') }}</b>; an owner who handles both shows as "Any customer type".</p>
    </div>
</div>
@endsection
