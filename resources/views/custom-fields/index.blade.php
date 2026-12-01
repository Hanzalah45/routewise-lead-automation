@extends('layouts.shell')
@section('title', __('Your own fields'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Your own fields') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Details your business wants on every lead, contact and deal, such as "Service needed", "Postcode" or "Budget". A field you add appears in the "Details" block of every lead, and in the lead export. Deleting a field also clears it from every lead.') }}</p>
    </header>

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <section class="min-w-0 flex-1" aria-label="{{ __('Your fields') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">Your fields · {{ $fields->count() }} of {{ \App\Models\CustomField::MAX_PER_WORKSPACE }}</h2>
            <ul role="list">
                @forelse ($fields as $f)
                    <li class="flex flex-wrap items-start gap-x-4 gap-y-2 border-t border-line px-5 py-4 md:px-8">
                        <div class="min-w-0 flex-1 basis-56">
                            <p class="truncate text-[15px] font-semibold">{{ $f->name }}</p>
                            <p class="mt-0.5 text-[12.5px] text-ink-3">{{ \App\Models\CustomField::KINDS[$f->kind] ?? $f->kind }}@if ($f->kind === 'choice') · {{ implode(', ', (array) $f->options) }}@endif</p>
                        </div>
                        <div class="ms-auto flex items-center gap-2">
                            <details class="relative" x-data="closer" @keydown.escape="close">
                                <summary class="{{ $btn }} cursor-pointer list-none" aria-label="Edit the field {{ $f->name }}">Edit</summary>
                                <button type="button" @click="close" class="fixed inset-0 z-40 cursor-default bg-ink/25" aria-label="{{ __('Close without saving') }}" tabindex="-1"></button>
                                <form method="post" action="{{ route('custom-fields.update', $f) }}" role="dialog" aria-label="Edit the field {{ $f->name }}" novalidate class="fixed inset-x-4 top-[14%] z-50 mx-auto grid max-h-[75dvh] max-w-sm gap-3 overflow-y-auto rounded-2xl border border-line bg-surface p-5 shadow-pop">@csrf @method('PUT')
                                    <p class="text-[15px] font-semibold">Edit "{{ $f->name }}"</p>
                                    <div>
                                        <label for="fname-{{ $f->id }}" class="mb-1 block text-[13px] font-medium text-ink-2">Name<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span></label>
                                        <input id="fname-{{ $f->id }}" name="name" value="{{ $f->name }}" required maxlength="40" autocomplete="off" class="h-10 w-full rounded-xl border border-line bg-surface px-3.5 text-[14px] outline-none focus:border-accent">
                                    </div>
                                    @if ($f->kind === 'choice')
                                        <div>
                                            <label for="fopt-{{ $f->id }}" class="mb-1 block text-[13px] font-medium text-ink-2">Options, one per line</label>
                                            <textarea id="fopt-{{ $f->id }}" name="options" rows="5" maxlength="2000" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2 text-[14px] outline-none focus:border-accent">{{ implode("\n", (array) $f->options) }}</textarea>
                                            <p class="mt-1 text-[12px] text-ink-3">{{ __('A lead whose value you remove from this list keeps it until someone changes it.') }}</p>
                                        </div>
                                    @endif
                                    <p class="text-[12.5px] text-ink-3">{{ __('The kind of field cannot be changed. Add a new one instead.') }}</p>
                                    <button type="submit" class="h-11 rounded-xl bg-accent text-[14px] font-medium text-accent-ink transition hover:opacity-90">{{ __('Save field') }}</button>
                                    <button type="button" @click="close" class="h-10 rounded-xl text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Cancel') }}</button>
                                </form>
                            </details>
                            <x-ui.confirm-delete :action="route('custom-fields.destroy', $f)" message="{{ __('This field is deleted, and its value is cleared from every lead. This cannot be undone.') }}" label="{{ __('Delete') }}" confirm="{{ __('Yes, delete field') }}"/>
                        </div>
                    </li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('No fields yet. Add the first one with the form (beside this list, or below it on a small screen), for example "Service needed" as a list of your services.') }}</li>
                @endforelse
            </ul>
        </section>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[400px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('New field') }}">
            <h2 class="{{ $h }}">{{ __('New field') }}</h2>
            @if ($full)
                <p class="mt-3 text-[13.5px] text-ink-2">You have reached the limit of {{ \App\Models\CustomField::MAX_PER_WORKSPACE }} fields. Delete one you no longer use to add another.</p>
            @else
                <form method="post" action="{{ route('custom-fields.store') }}" novalidate class="mt-4 flex flex-col gap-4">@csrf
                    <x-ui.f-input name="name" label="{{ __('Name') }}" required maxlength="40" placeholder="{{ __('Service needed') }}" hint="{{ __('2 to 40 characters. Shown on every lead.') }}"/>
                    <x-ui.f-select name="kind" label="{{ __('What kind') }}" required hint="{{ __('A list gives your team fixed choices, so reports stay clean.') }}">
                        @foreach (\App\Models\CustomField::KINDS as $key => $label)<option value="{{ $key }}" @selected(old('kind', 'text') === $key)>{{ $label }}</option>@endforeach
                    </x-ui.f-select>
                    <x-ui.f-area name="options" label="{{ __('Options (only for a list)') }}" rows="4" maxlength="2000" :value="old('options')" hint="{{ __('One per line, at least two, each up to 40 characters.') }}"/>
                    <button type="submit" class="h-11 rounded-xl bg-accent text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Add field') }}</button>
                </form>
            @endif
        </aside>
    </div>
</div>
@endsection
