@extends('layouts.shell')
@section('title', __('Audit log'))

@php
    $areas = ['' => 'All', 'auth' => 'Sign-in', 'account' => 'Account', 'member' => 'Members', 'team' => 'Team', 'invitation' => 'Invitations', 'workspace' => 'Workspace', 'owner' => 'Owners', 'source' => 'Sources', 'integration' => 'Integrations', 'billing' => 'Billing', 'call' => 'Calls', 'crm' => 'CRM', 'lead' => 'Leads','inbox' => 'Inbox', 'automation' => 'Automations'];
    $pill = 'inline-flex h-9 items-center rounded-full px-3 text-[13px] font-medium transition';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Audit log') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">Who did what, and when. Entries cannot be edited or deleted here. Times are in {{ app(\App\Support\WorkspaceTime::class)->zone() }}.</p>
    </header>
    <nav class="flex shrink-0 flex-wrap gap-1.5 border-t border-line px-5 py-3 md:px-8" aria-label="{{ __('Filter by area') }}">
        @foreach ($areas as $k => $text)
            <a href="{{ route('audit.index', array_filter(['area' => $k])) }}" @if ($area === $k) aria-current="page" @endif class="{{ $pill }} {{ $area === $k ? 'bg-accent-soft text-accent' : 'text-ink-2 hover:bg-surface-3' }}">{{ $text }}</a>
        @endforeach
    </nav>

    <div class="overflow-x-auto"><div class="min-w-[860px]">
    <div class="hidden shrink-0 items-center gap-x-4 border-y border-line px-5 py-2 text-[12px] font-medium uppercase tracking-wide text-ink-3 md:flex md:px-8" aria-hidden="true"><span class="w-36 shrink-0">{{ __('When') }}</span><span class="w-44 shrink-0">{{ __('Who') }}</span><span class="w-52 shrink-0">{{ __('Action') }}</span><span class="min-w-0 flex-1">{{ __('Detail') }}</span></div>
    <ul role="list" class="shrink-0">
        @forelse ($entries as $e)
            <li class="flex flex-wrap items-start gap-x-4 gap-y-1 border-b border-line px-5 py-3 text-[13.5px] md:px-8 md:flex-nowrap">
                <span class="clock w-36 shrink-0 text-ink-3" title="{{ $e->created_at }}">{{ app(\App\Support\WorkspaceTime::class)->show($e->created_at, 'j M Y, H:i:s') }}</span>
                <span class="w-44 shrink-0"><span class="block truncate font-medium">{{ $e->user?->name ?? 'System' }}</span><span class="clock block text-[12px] text-ink-3" title="{{ __('Network address the action came from') }}">{{ $e->ip }}</span></span>
                <span class="w-52 shrink-0 text-[13px]" title="{{ $e->action }}">{{ \App\Models\AuditLog::label($e->action) }}</span>
                <span class="min-w-0 flex-1 basis-56 break-words text-[13px] text-ink-2">{{ collect($e->meta ?? [])->map(fn ($v, $k) => $k.': '.(is_array($v) ? json_encode($v) : $v))->implode(' · ') }}</span>
            </li>
        @empty
            <li class="px-6 py-20 text-center"><p class="text-[15px] font-medium">Nothing recorded {{ $area ? 'in this area' : 'yet' }}.</p>@if ($area)<p class="mt-1 text-[13px] text-ink-3"><a href="{{ route('audit.index') }}" class="text-accent hover:underline">{{ __('Show all areas') }}</a></p>@endif</li>
        @endforelse
    </ul>
    </div></div>
    <x-ui.pager :page="$entries" noun="entries"/>
</div>
@endsection
