@extends('layouts.shell')
@section('title', __('Automations'))

@php
    $admin = auth()->user()->isAdmin();
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $tone = ['ok' => 'bg-ok-soft text-ok', 'failed' => 'bg-late-soft text-late', 'skipped' => 'bg-warn-soft text-warn'];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="flex shrink-0 flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Automations') }}</h1>
            <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('When something happens and the conditions hold, do something inside your CRM. Each time one acts, it is listed below.') }}</p>
        </div>
        @if ($admin)
            <a href="{{ route('automations.create') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>New automation</a>
        @endif
    </header>
    @unless ($admin)<p class="mx-5 mb-3 rounded-xl bg-surface-3 px-4 py-2.5 text-[13px] text-ink-2 md:mx-8" role="note">{{ __('Read-only. Only admins can change automations.') }}</p>@endunless

    <section class="shrink-0 border-t border-line" aria-label="{{ __('Your automations') }}">
        <h2 class="{{ $h }} px-5 pt-5 pb-1 md:px-8">Your automations · {{ $automations->count() }}</h2>
        <p class="px-5 pb-2 text-[12.5px] text-ink-3 md:px-8">{{ __('They only act inside your CRM: tasks, notes, owners and deal stages. They never send messages or call other systems.') }}</p>
        <ul role="list">
            @forelse ($automations as $a)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-line px-5 py-3.5 md:px-8 {{ $a->enabled ? '' : 'opacity-70' }}">
                    <span class="min-w-0 flex-1 basis-64">
                        <span class="flex items-center gap-2"><span class="truncate text-[14.5px] font-semibold">{{ $a->name }}</span><span class="shrink-0 rounded-full px-2 py-0.5 text-[12px] font-medium {{ $a->enabled ? 'bg-ok-soft text-ok' : 'bg-surface-3 text-ink-2' }}">{{ $a->enabled ? 'On' : 'Off' }}</span></span>
                        <span class="mt-0.5 block text-[13px] text-ink-3">{{ $a->summary() }}</span>
                    </span>
                    @if ($admin)
                        <form method="post" action="{{ route('automations.toggle', $a) }}">@csrf<button type="submit" class="{{ $btn }}" aria-label="{{ $a->enabled ? 'Turn off' : 'Turn on' }} {{ $a->name }}">{{ $a->enabled ? 'Turn off' : 'Turn on' }}</button></form>
                        <a href="{{ route('automations.edit', $a) }}" class="{{ $btn }}" aria-label="Edit {{ $a->name }}">Edit</a>
                        <x-ui.confirm-delete :action="route('automations.destroy', $a)" message="{{ __('Its run history is deleted with it.') }}" label="{{ __('Delete') }}" confirm="{{ __('Yes, delete') }}"/>
                    @endif
                </li>
            @empty
                <li class="border-t border-line px-6 py-16 text-center"><p class="text-[15px] font-medium">{{ __('No automations yet.') }}</p>@if ($admin)<p class="mt-1 text-[13px] text-ink-3">{{ __('Create one, for example: when a hot lead is saved, create a task to call within 2 hours.') }}</p>@endif</li>
            @endforelse
        </ul>
    </section>

    <section class="shrink-0 border-t border-line" aria-label="{{ __('Recent activity') }}">
        <h2 class="{{ $h }} px-5 pt-5 pb-1 md:px-8">Recent activity · {{ number_format($runs->total()) }}</h2>
        <p class="px-5 pb-2 text-[12.5px] text-ink-3 md:px-8">Newest first. Each automation acts once for each event. Times are in {{ app(\App\Support\WorkspaceTime::class)->zone() }}.</p>
        <ul role="list">
            @forelse ($runs as $r)
                <li class="flex flex-wrap items-start gap-x-4 gap-y-1 border-t border-line px-5 py-3 text-[13.5px] md:px-8">
                    <span class="clock w-36 shrink-0 text-ink-3">{{ app(\App\Support\WorkspaceTime::class)->show($r->created_at, 'j M, H:i:s') }}</span>
                    <span class="min-w-0 flex-1 basis-56"><span class="font-medium">{{ $r->automation?->name ?? 'Deleted automation' }}</span> <span class="clock text-[12.5px] text-ink-3">for {{ $r->subject }}</span><span class="block text-[13px] text-ink-2">{{ $r->message }}</span></span>
                    <span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ $tone[$r->status] ?? 'bg-surface-3 text-ink-2' }}">{{ ucfirst($r->status) }}</span>
                </li>
            @empty
                <li class="border-t border-line px-6 py-14 text-center text-[14px] text-ink-3">{{ __('No automation has acted yet. Its activity will appear here.') }}</li>
            @endforelse
        </ul>
        <x-ui.pager :page="$runs" noun="runs"/>
    </section>
</div>
@endsection
