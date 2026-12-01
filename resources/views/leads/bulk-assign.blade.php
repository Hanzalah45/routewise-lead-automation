@extends('layouts.shell')
@section('title', __('Give leads to someone'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $max = \App\Http\Controllers\BulkAssignController::MAX;
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('leads.list') }}" class="-my-3 inline-block py-3 text-[13px] text-ink-3 hover:text-ink"><span class="rtl:hidden">‹</span><span class="hidden rtl:inline">›</span> {{ __('Leads') }}</a>
        <h1 class="mt-1 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Give {{ number_format($leads->count()) }} {{ $leads->count() === 1 ? 'lead' : 'leads' }} to someone</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Check the list, choose who gets them, then confirm. Each lead gets a line in its history, the new person is told, and their reply clock starts. Nothing changes until you press the button.') }}</p>
        @if ($tooMany)<p class="mt-2 max-w-2xl rounded-xl bg-warn-soft px-4 py-2.5 text-[13px] text-warn" role="note">You ticked more than {{ $max }}. Only the first {{ $max }} are listed here. Do the rest afterwards.</p>@endif
    </header>

    <form method="post" action="{{ route('leads.bulk-assign.store') }}" novalidate class="border-t border-line">@csrf
        <section class="px-5 py-5 md:px-8" aria-label="{{ __('Who gets them') }}">
            <div class="grid max-w-xl gap-4">
                <div>
                    <label for="owner_id" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Who gets them') }}<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span></label>
                    <select id="owner_id" name="owner_id" required @error('owner_id') aria-invalid="true" aria-describedby="owner-err" @enderror class="h-11 w-full rounded-xl border bg-surface px-3.5 text-[14.5px] {{ $errors->has('owner_id') ? 'border-late' : 'border-line' }}">
                        <option value="" disabled @selected(! old('owner_id'))>{{ __('Choose a person…') }}</option>
                        @foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) old('owner_id') === (string) $o->id)>{{ $o->name }}</option>@endforeach
                        <option value="none" @selected(old('owner_id') === 'none')>{{ __('Nobody (take them off their owner)') }}</option>
                    </select>
                    @error('owner_id')<p id="owner-err" class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="reason" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Reason (optional)') }}</label>
                    <input id="reason" name="reason" maxlength="200" value="{{ old('reason') }}" placeholder="{{ __('Sara is on leave this week') }}" class="h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-[14.5px] outline-none placeholder:text-ink-3 focus:border-accent">
                    <p class="mt-1.5 text-[12.5px] text-ink-3">{{ __('Written on each lead\'s history and in the email to the new person.') }}</p>
                </div>
            </div>
            @if ($open < $leads->count())<p class="mt-4 max-w-xl text-[13px] text-ink-2" role="note">{{ $leads->count() - $open }} of these {{ $leads->count() - $open === 1 ? 'is' : 'are' }} closed and will be left alone.</p>@endif
        </section>

        <section class="border-t border-line" aria-label="{{ __('The leads') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">The {{ $leads->count() }} {{ $leads->count() === 1 ? 'lead' : 'leads' }}</h2>
            <ul role="list">
                @foreach ($leads as $l)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line px-5 py-2.5 md:px-8">
                        <input type="hidden" name="ids[]" value="{{ $l->uuid }}">
                        <span class="min-w-0 flex-1 basis-48 truncate text-[14px] font-medium">{{ $l->fullName() }}@if ($l->isClosed()) <span class="ms-1 rounded-md bg-surface-3 px-1.5 py-0.5 text-[11px] font-medium text-ink-2">{{ __('Closed') }}</span>@endif</span>
                        <span class="w-44 shrink-0 truncate text-[12.5px] text-ink-3">Now: {{ $l->owner?->name ?? 'Unassigned' }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        <div class="sticky bottom-0 flex flex-wrap items-center gap-3 border-t border-line bg-surface/95 px-5 py-3 backdrop-blur md:px-8">
            <button type="submit" class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">Give {{ $leads->count() === 1 ? 'this lead' : 'these '.$leads->count().' leads' }}</button>
            <a href="{{ route('leads.list') }}" class="text-[13.5px] text-ink-3 hover:text-ink">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
@endsection
