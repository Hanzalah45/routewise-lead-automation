@extends('layouts.shell')
@section('title', __('Trash'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Trash') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">Contacts, companies and deals you delete wait here for {{ $days }} days. Bring one back and it returns with its notes and tasks, and with the deals and contacts that were linked to it, if they are still there. After {{ $days }} days it is removed for good.</p>
        <p class="mt-1 max-w-2xl text-[12.5px] text-ink-3">{{ __('You see what you created or own. Managers and admins see everything.') }}</p>
    </header>

    <section class="min-w-0 border-t border-line" aria-label="{{ __('Deleted records') }}">
        <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">In the trash · {{ number_format($items->total()) }}</h2>
        <ul role="list">
            @forelse ($items as $t)
                @php($left = max(0, (int) ceil(now()->floatDiffInDays($t->expires_at, false))))
                <li class="flex flex-wrap items-start gap-x-4 gap-y-3 border-t border-line px-5 py-4 md:px-8">
                    <div class="min-w-0 flex-1 basis-64">
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="rounded-full bg-surface-3 px-2.5 py-0.5 text-[12px] font-medium text-ink-2">{{ \App\Models\TrashItem::KINDS[$t->kind] ?? $t->kind }}</span>
                            <span class="min-w-0 break-words text-[15px] font-semibold">{{ $t->title }}</span>
                        </p>
                        @if ($t->detail)<p class="mt-0.5 break-words text-[13px] text-ink-2">{{ $t->detail }}</p>@endif
                        <p class="mt-1 text-[12.5px] text-ink-3">Deleted {{ $t->deleted_at->diffForHumans() }}@if ($t->deleted_by) by {{ $t->deleted_by }}@endif. Removed for good in {{ $left }} {{ $left === 1 ? 'day' : 'days' }}.</p>
                    </div>
                    <div class="ms-auto flex items-center gap-2">
                        <form method="post" action="{{ route('trash.restore', $t) }}">@csrf<button type="submit" class="{{ $btn }}" aria-label="Bring back {{ $t->title }}">Bring back</button></form>
                        <x-ui.confirm-delete :action="route('trash.destroy', $t)" message="{{ __('This is removed for good and cannot be brought back.') }}" label="{{ __('Remove') }}" confirm="{{ __('Yes, remove for good') }}"/>
                    </div>
                </li>
            @empty
                <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">The trash is empty. When you delete a contact, company or deal it waits here for {{ $days }} days.</li>
            @endforelse
        </ul>
        <x-ui.pager :page="$items" noun="items"/>
    </section>
</div>
@endsection
