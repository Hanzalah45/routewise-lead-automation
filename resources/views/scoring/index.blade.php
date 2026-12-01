@extends('layouts.shell')
@section('title', __('Scoring rules'))

@php
    $admin = auth()->user()->isAdmin();
    $field = 'h-10 w-full rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition placeholder:text-ink-3 focus:border-accent';
    $label = 'mb-1 block text-[12.5px] font-medium text-ink-2';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="flex shrink-0 flex-wrap items-end justify-between gap-x-6 gap-y-3 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Scoring rules') }}</h1>
            <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Each rule adds or removes points. A lead\'s score is the total, kept between 0 and 100. Change a value, try a made-up lead in the test box (beside this list, or below it on a small screen), then press Save rules to use it on real leads.') }}</p>
        </div>
    </header>

    @unless ($admin)<p class="mx-5 mb-3 rounded-xl bg-surface-3 px-4 py-2.5 text-[13px] text-ink-2 md:mx-8" role="note">{{ __('Read-only. Only admins can edit rules.') }}</p>@endunless

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <form method="post" action="{{ route('scoring.update') }}" novalidate class="min-w-0 flex-1">
            @csrf @method('PUT')
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-5 pb-3 md:px-8">
                <div>
                    <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">Rules · {{ $rules->count() }}</h2>
                    <p class="mt-1 text-[12.5px] text-ink-3">Hot from {{ $tiers['hot'] }} points, warm from {{ $tiers['warm'] }}. Spam signals override the tier. Every rule needs a points value, from −100 to 100.</p>
                </div>
                @if ($admin)<button type="submit" class="h-10 rounded-xl bg-accent px-5 text-[14px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Save rules') }}</button>@endif
            </div>
            @if ($errors->any())<p class="mx-5 mb-3 rounded-xl bg-late-soft px-4 py-2.5 text-[13px] text-late md:mx-8" role="alert"><b>{{ __('Not saved.') }}</b> @if ($errors->has('rules.*') || collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'rules.')))<span class="block">{{ __('Fix the rules marked below, then press Save rules again.') }}</span>@else @foreach ($errors->all() as $message)<span class="block">{{ $message }}</span>@endforeach @endif</p>@endif

            <ul role="list">
                @forelse ($rules as $rule)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-line px-5 py-3.5 md:px-8">
                        <span class="min-w-0 flex-1 basis-56"><span class="block text-[14.5px] font-medium">{{ $rule->label }}</span><span class="block text-[13px] text-ink-3">{{ $rule->description }}</span>@if ($errors->has('rules.'.$rule->id.'.points'))<span class="mt-1 block text-[13px] font-medium text-late">{{ $rule->label }}: {{ $errors->first('rules.'.$rule->id.'.points') }}</span>@endif</span>
                        <span class="flex items-center gap-2">
                            <label class="sr-only" for="pts-{{ $rule->id }}">Points for {{ $rule->label }}</label>
                            <input id="pts-{{ $rule->id }}" type="number" step="1" min="-100" max="100" name="rules[{{ $rule->id }}][points]" value="{{ old('rules.'.$rule->id.'.points', $rule->points) }}" required @if ($errors->has('rules.'.$rule->id.'.points')) aria-invalid="true" @endif @disabled(! $admin) class="clock h-10 w-20 rounded-lg border border-line bg-surface px-2 text-end text-[14px] outline-none focus:border-accent disabled:opacity-60">
                            <span class="text-[12.5px] text-ink-3">{{ __('points') }}</span>
                        </span>
                        <label class="flex min-h-11 cursor-pointer items-center gap-2 text-[13px] text-ink-2 md:min-h-0">
                            <input type="hidden" name="rules[{{ $rule->id }}][active]" value="0">
                            <input type="checkbox" name="rules[{{ $rule->id }}][active]" value="1" @checked(old('rules.'.$rule->id.'.active', $rule->active)) @disabled(! $admin) class="size-4 accent-[var(--accent)]">
                            Used
                        </label>
                    </li>
                @empty
                    <li class="border-t border-line px-6 py-16 text-center text-[14px] text-ink-3">{{ __('No scoring rules exist for this workspace.') }}</li>
                @endforelse
            </ul>
        </form>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[400px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('Try a lead') }}" x-data="simulator">
            <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Try a lead') }}</h2>
            <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Scores a made-up lead with the values on the left, even ones you have not saved. Nothing is saved from here, and real leads use only saved rules.') }}</p>

            <form x-ref="form" action="{{ route('scoring.simulate') }}" method="post" novalidate class="mt-4 grid grid-cols-2 gap-3" x-on:input="soon" x-on:submit.prevent="run">
                @csrf
                <div><label class="{{ $label }}" for="s-name">{{ __('Name') }}</label><input id="s-name" name="name" maxlength="160" value="Elena Fischer" class="{{ $field }}"></div>
                <div><label class="{{ $label }}" for="s-email">{{ __('Email') }}</label><input id="s-email" name="email" maxlength="254" value="elena@northbeam-logistics.example" class="{{ $field }}"></div>
                <div><label class="{{ $label }}" for="s-company">{{ __('Company') }}</label><input id="s-company" name="company" maxlength="160" value="Northbeam Logistics" class="{{ $field }}"></div>
                <div><label class="{{ $label }}" for="s-title">{{ __('Job title') }}</label><input id="s-title" name="job_title" maxlength="160" value="Head of Operations" class="{{ $field }}"></div>
                <div><label class="{{ $label }}" for="s-phone">{{ __('Phone') }}</label><input id="s-phone" name="phone" maxlength="40" value="+49 30 5550 1187" class="{{ $field }}"></div>
                <div><label class="{{ $label }}" for="s-country">{{ __('Country') }}</label><input id="s-country" name="country" maxlength="60" value="DE" class="{{ $field }}"></div>
                <div class="col-span-2"><label class="{{ $label }}" for="s-msg">{{ __('Message') }}</label><textarea id="s-msg" name="message" rows="3" maxlength="5000" class="w-full rounded-lg border border-line bg-surface px-3 py-2 text-[14px] outline-none focus:border-accent">We need pricing for about 40 seats and would like a demo this week.</textarea></div>
            </form>

            <section class="mt-6 rounded-2xl border border-line p-4" aria-live="polite" aria-label="{{ __('Score result') }}" x-bind:class="panelClass">
                <p class="text-[13px] text-late" x-show="failed" x-cloak>{{ __('Could not score this lead. Check your connection and change a field to try again.') }}</p>
                <div x-show="showResult" x-cloak>
                    <div class="flex items-center gap-3"><span class="clock text-[40px] font-medium leading-none" x-text="score">0</span><span class="text-[13px] text-ink-3">{{ __('of 100') }}</span><span x-bind:class="tierClass" x-text="tier"></span></div>
                    <p class="mt-2 text-[13px] text-ink-2" x-text="note"></p>
                    <ul class="mt-3 grid gap-2.5" role="list">
                        <template x-for="line in lines" x-bind:key="line.key">
                            <li class="flex items-start justify-between gap-3 border-t border-line pt-2.5"><span class="min-w-0"><span class="block text-[13.5px] font-medium" x-text="line.label"></span><span class="block text-[12.5px] text-ink-3" x-text="line.detail"></span></span><span x-bind:class="line.cls" x-text="line.text"></span></li>
                        </template>
                    </ul>
                    <p class="mt-3 text-[13px] text-ink-3" x-show="empty" x-cloak>{{ __('No rule matched this lead, so its score is 0.') }}</p>
                </div>
                <p class="text-[13px] text-ink-3" x-show="waiting">{{ __('Scoring…') }}</p>
            </section>
        </aside>
    </div>
</div>
@endsection
