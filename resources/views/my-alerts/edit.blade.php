@extends('layouts.shell')
@section('title', __('My alerts'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $in = 'h-11 w-full rounded-xl border bg-surface px-3.5 text-[14.5px] outline-none transition focus:border-accent';
    // After a failed save the boxes show what was just ticked (an unticked box sends nothing, so "no old value" means unticked).
    $on = fn (string $k) => session()->hasOldInput() ? (bool) old($k) : (bool) $prefs->{$k};
    $switches = [
        'email_arrived' => ['A new lead is given to me', 'An email when a lead is assigned to you or arrives for your team.'],
        'email_mentions' => ['A teammate tells me about a lead', 'An email when someone chooses you in the Tell box of a note.'],
        'email_nudges' => ['My daily reminder about leads with no next step', 'One email each morning, only on days there is something to plan.'],
    ];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('My alerts') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Your own settings in this workspace. They only change the emails sent to you, not what your colleagues get.') }}</p>
    </header>

    <form method="post" action="{{ route('my-alerts.update') }}" novalidate class="max-w-xl border-t border-line px-5 py-6 md:px-8">@csrf @method('PUT')
        <section aria-labelledby="quiet-h">
            <h2 id="quiet-h" class="{{ $h }}">{{ __('Quiet hours') }}</h2>
            <p class="mt-1 text-[13.5px] text-ink-2">Courtesy emails that arrive in these hours wait and are sent when they end. Times are in your workspace's time zone ({{ $zone }}), where it is now {{ $now }}.</p>
            <div class="mt-3 grid grid-cols-2 gap-3">
                <div>
                    <label for="quiet_from" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('From') }}</label>
                    <input id="quiet_from" type="time" name="quiet_from" value="{{ old('quiet_from', $prefs->quiet_from) }}" class="{{ $in }} {{ $errors->has('quiet_from') ? 'border-late' : 'border-line' }}" @error('quiet_from') aria-invalid="true" aria-describedby="qf-err" @enderror>
                    @error('quiet_from')<p id="qf-err" class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="quiet_to" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Until') }}</label>
                    <input id="quiet_to" type="time" name="quiet_to" value="{{ old('quiet_to', $prefs->quiet_to) }}" class="{{ $in }} {{ $errors->has('quiet_to') ? 'border-late' : 'border-line' }}" @error('quiet_to') aria-invalid="true" aria-describedby="qt-err" @enderror>
                    @error('quiet_to')<p id="qt-err" class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
                </div>
            </div>
            <p class="mt-2 text-[12.5px] text-ink-3">Example: from 22:00 until 07:00 holds emails overnight. Leave both empty for no quiet hours.
                @if ($prefs->hasQuietHours())<span class="font-medium {{ $quietNow ? 'text-warn' : 'text-ok' }}"> Right now your quiet hours are {{ $quietNow ? 'on: courtesy emails are waiting' : 'off' }}.</span>@endif</p>
        </section>

        <fieldset class="mt-8">
            <legend class="{{ $h }}">{{ __('Send me an email when') }}</legend>
            <div class="mt-2 grid gap-1">
                @foreach ($switches as $key => [$label, $hint])
                    <label class="flex min-h-11 cursor-pointer items-start gap-3 py-2 md:min-h-0">
                        <input type="checkbox" name="{{ $key }}" value="1" @checked($on($key)) class="mt-0.5 size-4 shrink-0 accent-[var(--accent)]">
                        <span><span class="block text-[14px] font-medium">{{ $label }}</span><span class="block text-[12.5px] text-ink-3">{{ $hint }}</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <p class="mt-6 rounded-xl bg-surface-2 px-4 py-3 text-[13px] text-ink-2" role="note"><b class="font-medium text-ink">{{ __('Never held back or switched off:') }}</b> {{ __('a missed first reply, "still unanswered", the Monday report and the alerts to the manager address. They are what stops a customer from being missed.') }}</p>

        <div class="mt-6 flex items-center gap-3">
            <button type="submit" class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Save my alerts') }}</button>
            <a href="{{ route('settings.hub') }}" class="text-[13.5px] text-ink-3 hover:text-ink">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
@endsection
