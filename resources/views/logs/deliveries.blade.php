@extends('layouts.shell')
@section('title', __('Deliveries'))

@php
    $pill = 'inline-flex h-9 items-center gap-1.5 rounded-full px-3 text-[13px] font-medium transition';
    $outcome = request('outcome');
    $tone = ['accepted' => 'bg-ok-soft text-ok', 'duplicate_delivery' => 'bg-accent-soft text-accent', 'invalid_signature' => 'bg-late-soft text-late', 'expired' => 'bg-late-soft text-late', 'validation_failed' => 'bg-warn-soft text-warn', 'unknown_source' => 'bg-late-soft text-late', 'inactive_source' => 'bg-surface-3 text-ink-2', 'too_large' => 'bg-warn-soft text-warn'];
    $tabs = [null => ['All', $accepted + $rejected], 'accepted' => ['Accepted', $accepted], 'rejected' => ['Rejected', $rejected]];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Deliveries') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Every request that reached a webhook address, including the ones that were refused. The content is not stored here, only a fingerprint and its size.') }}</p>
    </header>
    <nav class="flex shrink-0 flex-wrap gap-1.5 border-t border-line px-5 py-3 md:px-8" aria-label="{{ __('Filter by outcome') }}">
        @foreach ($tabs as $k => [$text, $n])
            <a href="{{ route('deliveries.index', array_filter(['outcome' => $k])) }}" @if (($outcome ?: null) === $k) aria-current="page" @endif class="{{ $pill }} {{ ($outcome ?: null) === $k ? 'bg-accent-soft text-accent' : 'text-ink-2 hover:bg-surface-3' }}">{{ $text }} <span class="clock text-[12px] opacity-80">{{ number_format($n) }}</span></a>
        @endforeach
    </nav>

    <div class="overflow-x-auto"><div class="min-w-[940px]">
    <div class="hidden shrink-0 items-center gap-x-4 border-y border-line px-5 py-2 text-[12px] font-medium uppercase tracking-wide text-ink-3 md:flex md:px-8" aria-hidden="true"><span class="w-36 shrink-0">{{ __('Time') }}</span><span class="w-36 shrink-0">{{ __('Source') }}</span><span class="min-w-0 flex-1">{{ __('Outcome') }}</span><span class="w-12 shrink-0" title="{{ __('Answer code sent back') }}">{{ __('HTTP') }}</span><span class="w-36 shrink-0">{{ __('Lead') }}</span><span class="w-32 shrink-0">{{ __('Sender IP address') }}</span><span class="w-16 shrink-0 text-end">{{ __('Size') }}</span></div>
    <ul role="list" class="shrink-0">
        @forelse ($deliveries as $d)
            <li class="flex flex-wrap items-start gap-x-4 gap-y-1 border-b border-line px-5 py-3 text-[13.5px] md:px-8 md:flex-nowrap">
                <span class="w-36 shrink-0"><span class="clock block" title="{{ $d->created_at }}">{{ app(\App\Support\WorkspaceTime::class)->show($d->created_at, 'j M, H:i:s') }}</span><span class="block text-[12px] text-ink-3">{{ $d->created_at->diffForHumans() }}</span></span>
                <span class="w-36 shrink-0 truncate" title="{{ $d->source?->name ?? $d->source_slug }}">{{ $d->source?->name ?? $d->source_slug }}</span>
                <span class="min-w-0 flex-1 basis-40"><span class="rounded-full px-2 py-0.5 text-[12px] font-medium {{ $tone[$d->outcome] ?? 'bg-surface-3 text-ink-2' }}">{{ ucfirst(str_replace('_', ' ', $d->outcome)) }}</span>@if ($d->error && $d->outcome !== 'accepted')<span class="mt-1 block break-words text-[12.5px] text-ink-3">{{ ['missing' => 'No signature was sent with this request.', 'mismatch' => 'The signature did not match this source\'s secret.', 'expired' => 'The signature was too old.', 'malformed' => 'The signature was not in the expected form.'][$d->error] ?? $d->error }}</span>@endif</span>
                <span class="clock w-12 shrink-0" title="{{ __('Answer code sent back') }}">{{ $d->http_status }}</span>
                <span class="w-36 shrink-0 truncate">@if ($d->lead)<a href="{{ route('leads.show', $d->lead) }}" class="text-accent hover:underline">{{ $d->lead->fullName() }}</a>@else<span class="text-ink-3">{{ __('None') }}</span>@endif</span>
                <span class="clock w-32 shrink-0 truncate text-ink-3">{{ $d->ip }}</span>
                <span class="clock w-16 shrink-0 text-end text-ink-3" title="{{ __('Size of the request in bytes') }}">{{ number_format($d->payload_bytes) }} bytes</span>
            </li>
        @empty
            <li class="px-6 py-20 text-center"><p class="text-[15px] font-medium">No deliveries {{ $outcome ? 'in this view' : 'yet' }}.</p></li>
        @endforelse
    </ul>
    </div></div>
    <x-ui.pager :page="$deliveries" noun="deliveries"/>
</div>
@endsection
