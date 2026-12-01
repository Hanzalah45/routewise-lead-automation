@extends('layouts.shell')
@section('title', __('Your other tools'))

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Your other tools') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Already use HubSpot or Pipedrive, or keep leads in a Google Sheet? HizFlow can send a copy of every new lead there while your team answers them here. A copy is made once, when the lead is saved. Later changes are not sent, and nothing flows back.') }}</p>
    </header>

    <div class="w-full min-w-0 max-w-3xl border-t border-line px-5 py-6 md:px-8">

        @forelse ($connectors as $c)
            @php $n = ($counts[$c->id] ?? collect())->pluck('n', 'status'); @endphp
            <div class="mb-3 rounded-2xl border border-line px-4 py-3.5">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0"><a href="{{ route('connectors.edit', $c->uuid) }}" class="break-words text-[15px] font-semibold hover:underline">{{ $c->name }}</a><p class="text-[12.5px] text-ink-3">{{ $c->label() }}</p></div>
                    <span class="rounded-full px-2.5 py-0.5 text-[12px] font-medium {{ ! $c->active ? 'bg-surface-3 text-ink-2' : ($c->last_error ? 'bg-late-soft text-late' : 'bg-ok-soft text-ok') }}">{{ ! $c->active ? 'Paused' : ($c->last_error ? 'Needs attention' : 'On') }}</span>
                </div>
                <p class="mt-2 text-[13px] text-ink-2">{{ (int) ($n['sent'] ?? 0) }} sent · {{ (int) (($n['pending'] ?? 0) + ($n['sending'] ?? 0)) }} waiting · {{ (int) ($n['dead'] ?? 0) }} need attention</p>
                @if ($c->last_error)<p class="mt-1 text-[12.5px] text-late">{{ $c->last_error }}</p>@endif
                <div class="mt-3 flex flex-wrap gap-2 text-[13px]">
                    <a href="{{ route('connectors.edit', $c->uuid) }}" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 font-medium text-ink-2 hover:bg-surface-3">Settings</a>
                    <a href="{{ route('connectors.deliveries', $c->uuid) }}" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 font-medium text-ink-2 hover:bg-surface-3">What was sent</a>
                </div>
            </div>
        @empty
            <p class="mb-4 text-[14px] text-ink-2">{{ __('Nothing connected yet.') }}</p>
        @endforelse

        <h2 class="mt-6 text-[15px] font-semibold">{{ __('Connect a tool') }}</h2>
        @if ($full)
            <p class="mt-2 text-[13.5px] text-ink-3">You have reached the limit of {{ \App\Models\Connector::MAX_PER_WORKSPACE }} connected tools. Remove one to add another.</p>
        @else
            <div class="mt-3 grid gap-2 sm:grid-cols-3">
                @foreach ($kinds as $key => $label)
                    <a href="{{ route('connectors.create', ['kind' => $key]) }}" class="flex min-h-[3.25rem] items-center rounded-xl border border-line px-4 py-3 text-[14px] font-medium transition hover:bg-surface-2">{{ $label }}</a>
                @endforeach
            </div>
        @endif
        <p class="mt-6 text-[12.5px] text-ink-3">{{ __('Only people who agreed to be contacted are saved as leads, so only they are copied. Someone who asks for their data to be erased is never copied. The tools you connect have their own privacy rules; you are responsible for what you keep there.') }}</p>
    </div>
</div>
@endsection
