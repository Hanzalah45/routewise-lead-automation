@extends('layouts.shell')
@section('title', __('Tags'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Tags') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Short labels your team puts on leads, contacts, companies and deals, such as "VIP" or "Quote sent", and filters by on the Leads page. Add a tag on any lead. Here you rename or delete them: renaming changes it on every lead, deleting only removes the label, never the leads.') }}</p>
    </header>

    <section class="border-t border-line" aria-label="{{ __('Your tags') }}">
        <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">Your tags · {{ number_format($total) }} of {{ \App\Models\Tag::MAX_PER_WORKSPACE }}</h2>
        <ul role="list">
            @forelse ($tags as $t)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-line px-5 py-3 md:px-8">
                    <div class="min-w-0 flex-1 basis-56">
                        <a href="{{ route('leads.list', ['tag' => $t->name]) }}" class="block truncate text-[15px] font-semibold hover:underline">{{ $t->name }}</a>
                        <span class="text-[12.5px] text-ink-3">{{ number_format($t->leads_count) }} {{ $t->leads_count === 1 ? 'lead' : 'leads' }}@if ($t->contacts_count) · {{ number_format($t->contacts_count) }} {{ $t->contacts_count === 1 ? 'contact' : 'contacts' }}@endif @if ($t->companies_count) · {{ number_format($t->companies_count) }} {{ $t->companies_count === 1 ? 'company' : 'companies' }}@endif @if ($t->deals_count) · {{ number_format($t->deals_count) }} {{ $t->deals_count === 1 ? 'deal' : 'deals' }}@endif</span>
                    </div>
                    <div class="ms-auto flex flex-wrap items-center gap-2">
                        <details class="relative" x-data="closer" @keydown.escape="close">
                            <summary class="{{ $btn }} cursor-pointer list-none" aria-label="Rename the tag {{ $t->name }}">Rename</summary>
                            <button type="button" @click="close" class="fixed inset-0 z-40 cursor-default bg-ink/25" aria-label="{{ __('Close without saving') }}" tabindex="-1"></button>
                            <form method="post" action="{{ route('tags.update', $t) }}" role="dialog" aria-label="Rename the tag {{ $t->name }}" novalidate class="fixed inset-x-4 top-[24%] z-50 mx-auto grid max-w-sm gap-3 rounded-2xl border border-line bg-surface p-5 shadow-pop">@csrf @method('PUT')
                                <p class="text-[15px] font-semibold">Rename "{{ $t->name }}"</p>
                                <div>
                                    <label for="rename-{{ $t->id }}" class="mb-1 block text-[13px] font-medium text-ink-2">New name<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span></label>
                                    <input id="rename-{{ $t->id }}" name="name" value="{{ $t->name }}" required maxlength="30" autocomplete="off" class="h-10 w-full rounded-xl border border-line bg-surface px-3.5 text-[14px] outline-none focus:border-accent">
                                </div>
                                <button type="submit" class="h-11 rounded-xl bg-accent text-[14px] font-medium text-accent-ink transition hover:opacity-90">{{ __('Save name') }}</button>
                                <button type="button" @click="close" class="h-10 rounded-xl text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Cancel') }}</button>
                            </form>
                        </details>
                        <x-ui.confirm-delete :action="route('tags.destroy', $t)" :message="'The tag \"'.$t->name.'\" will be taken off '.number_format($t->leads_count).' '.($t->leads_count === 1 ? 'lead' : 'leads').'. The leads stay.'" label="Delete" confirm="Yes, delete tag"/>
                    </div>
                </li>
            @empty
                <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('No tags yet. Open any lead and type a tag under "Tags".') }}</li>
            @endforelse
        </ul>
        <x-ui.pager :page="$tags" noun="tags"/>
    </section>
</div>
@endsection
