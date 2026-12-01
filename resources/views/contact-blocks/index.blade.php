@extends('layouts.shell')
@section('title', __('Do not contact'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Do not contact') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Email addresses and phone numbers of people who asked to be left alone. Nothing can be sent to them from HizFlow, and a new enquiry from the same address or number is kept but held: it is not routed and nobody is alerted. You can also put someone here from their lead page.') }}</p>
    </header>

    <section class="border-t border-line px-5 py-5 md:px-8" aria-label="{{ __('Add to the list') }}">
        <form method="post" action="{{ route('contact-blocks.store') }}" novalidate class="grid max-w-xl gap-3">@csrf
            <div>
                <label for="value" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Email address or phone number') }}<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span></label>
                <input id="value" name="value" value="{{ is_string(old('value')) ? old('value') : '' }}" required maxlength="254" autocomplete="off" placeholder="name@example.com or +44 7700 900123" class="h-11 w-full rounded-xl border {{ $errors->has('value') ? 'border-late' : 'border-line' }} bg-surface px-3.5 text-[14.5px] outline-none placeholder:text-ink-3 focus:border-accent">
                @error('value')<p class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="reason" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Reason (optional)') }}</label>
                <input id="reason" name="reason" value="{{ is_string(old('reason')) ? old('reason') : '' }}" maxlength="200" placeholder="{{ __('Asked by phone on 3 Dec') }}" class="h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-[14.5px] outline-none placeholder:text-ink-3 focus:border-accent">
            </div>
            <div><button type="submit" class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Add to the list') }}</button></div>
        </form>
    </section>

    <section class="border-t border-line" aria-label="{{ __('The list') }}">
        <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">On the list · {{ number_format($total) }}</h2>
        <ul role="list">
            @forelse ($blocks as $b)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-line px-5 py-3 md:px-8">
                    <div class="min-w-0 flex-1 basis-56">
                        <span class="block truncate text-[15px] font-semibold">{{ $b->value }}</span>
                        <span class="text-[12.5px] text-ink-3">{{ $b->kind === 'email' ? 'Email' : 'Phone' }}@if ($b->reason) · {{ $b->reason }}@endif · added {{ $b->created_at->format('j M Y') }}@if ($b->created_by) by {{ $b->created_by }}@endif</span>
                    </div>
                    <x-ui.confirm-delete :action="route('contact-blocks.destroy', $b)" :message="'New enquiries from '.$b->value.' will be handled normally again. Leads already marked as not to be contacted stay that way until you allow them one by one.'" label="{{ __('Remove') }}" confirm="{{ __('Yes, remove') }}"/>
                </li>
            @empty
                <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('Nobody is on the list. Add an address above, or open a lead and choose "Do not contact".') }}</li>
            @endforelse
        </ul>
        <x-ui.pager :page="$blocks" noun="entries"/>
    </section>
</div>
@endsection
