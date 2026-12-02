@extends('layouts.shell')
@section('title', __('Response time'))

@php
    $admin = auth()->user()->isAdmin();
    $dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $box = 'flex min-h-11 cursor-pointer items-center gap-2.5 text-[14px] md:min-h-0';
    $chk = 'size-4 accent-[var(--accent)]';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Response time') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('How quickly a person must make first contact, what happens when they do not, and the instant reply a lead receives.') }}</p>
    </header>
    @unless ($admin)<p class="mx-5 mb-3 rounded-xl bg-surface-3 px-4 py-2.5 text-[13px] text-ink-2 md:mx-8" role="note">{{ __('Read-only. Only admins can change the response rules.') }}</p>@endunless

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <form method="post" action="{{ route('engage.update') }}" novalidate class="min-w-0 flex-1">
            @csrf @method('PUT')
            <fieldset @disabled(! $admin) class="m-0 min-w-0 border-0 p-0">
                <section class="px-5 py-6 md:px-8" aria-label="{{ __('First-contact deadlines') }}">
                    <h2 class="{{ $h }}">{{ __('First-contact deadlines') }}</h2>
                    <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Minutes from the moment a lead is routed to its owner until a person must have made contact.') }}</p>
                    <div class="mt-4 grid max-w-3xl gap-5 sm:grid-cols-3">
                        <x-ui.f-input name="minutes_hot" label="{{ __('Hot lead (minutes)') }}" type="number" required min="1" max="1440" step="1" inputmode="numeric" :value="$minutes['hot']" hint="{{ __('1 to 1,440 (one day)') }}"/>
                        <x-ui.f-input name="minutes_warm" label="{{ __('Warm lead (minutes)') }}" type="number" required min="1" max="2880" step="1" inputmode="numeric" :value="$minutes['warm']" hint="{{ __('1 to 2,880 (two days)') }}"/>
                        <x-ui.f-input name="minutes_cold" label="{{ __('Cold lead (minutes)') }}" type="number" required min="1" max="10080" step="1" inputmode="numeric" :value="$minutes['cold']" hint="{{ __('1 to 10,080 (one week)') }}"/>
                        <x-ui.f-input name="fast_track_minutes" label="{{ __('Fast track (minutes)') }}" type="number" required min="1" max="240" step="1" inputmode="numeric" :value="$fast" hint="{{ __('Buying intent with high urgency, whatever the tier. 1 to 240.') }}"/>
                        <x-ui.f-input name="second_level_minutes" label="{{ __('Second window (minutes)') }}" type="number" required min="1" max="1440" step="1" inputmode="numeric" :value="$second" hint="{{ __('Given to the new owner after a reassignment. 1 to 1,440.') }}"/>
                        <div class="sm:col-span-3"><x-ui.f-input name="manager_email" label="{{ __('Manager email') }}" type="email" required maxlength="190" :value="$manager" hint="{{ __('Gets an alert when a deadline is missed, once email sending is set up (see Integrations). Every alert is also listed in the Outbox.') }}"/></div>
                    </div>
                </section>

                <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Business hours') }}">
                    <h2 class="{{ $h }}">{{ __('Business hours') }}</h2>
                    <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Off by default: the clock runs around the clock.') }}</p>
                    <label class="{{ $box }} mt-4"><input type="checkbox" id="hours_enabled" name="hours_enabled" value="1" class="{{ $chk }}" @checked(session()->hasOldInput() ? old('hours_enabled') : $hours['enabled'])>Only count minutes inside working hours</label>
                    <div class="mt-4 grid max-w-3xl gap-5 sm:grid-cols-3">
                        <x-ui.f-input name="hours_start" label="{{ __('Day starts') }}" type="time" required :value="$hours['start']"/>
                        <x-ui.f-input name="hours_end" label="{{ __('Day ends') }}" type="time" required :value="$hours['end']"/>
                        <x-ui.f-input name="hours_timezone" label="{{ __('Time zone') }}" required maxlength="64" :value="$hours['timezone']" placeholder="{{ __('Asia/Karachi') }}" list="tz-list" hint="{{ __('City name, like Europe/Berlin. Overnight shifts are not supported: the day must end after it starts.') }}"/><datalist id="tz-list">@foreach (DateTimeZone::listIdentifiers() as $tz)<option value="{{ $tz }}"></option>@endforeach</datalist>
                    </div>
                    <fieldset class="mt-5 min-w-0 border-0 p-0">
                        <legend class="mb-2 text-[13px] font-medium text-ink-2">{{ __('Working days') }}</legend>
                        <div class="flex flex-wrap gap-x-5 gap-y-2">
                            @foreach ($dayNames as $n => $label)
                                <label class="{{ $box }}"><input type="checkbox" name="hours_days[]" value="{{ $n }}" class="{{ $chk }}" @checked(in_array($n, session()->hasOldInput() ? (array) old('hours_days', []) : $hours['days']))>{{ $label }}</label>
                            @endforeach
                        </div>
                        @error('hours_days')<p class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
                    </fieldset>
                    <div class="mt-5 grid max-w-3xl gap-5">
                        <x-ui.f-area name="closed_dates" label="{{ __('Closed days (holidays)') }}" :value="$closed" rows="3" placeholder="2026-12-25" hint="{{ __('One date per line, written YYYY-MM-DD. On these days no minutes count towards a deadline, even on a working weekday. Only used when business hours are switched on.') }}"/>
                    </div>
                </section>

                <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Instant reply') }}">
                    <h2 class="{{ $h }}">{{ __('Instant reply') }}</h2>
                    <p class="mt-1 text-[12.5px] text-ink-3">Sent within seconds to leads who gave consent and a valid phone number. @unless (\App\Services\Messaging\WhatsAppConnection::isConnected())WhatsApp is not connected, so for now this reply is only recorded on the lead, not sent. Connect WhatsApp under Integrations.@endunless</p>
                    <label class="{{ $box }} mt-4"><input type="checkbox" id="auto_reply" name="auto_reply" value="1" class="{{ $chk }}" @checked(session()->hasOldInput() ? old('auto_reply') : $autoReply)>Send an automatic first reply</label>
                    <div class="mt-4 max-w-md grid gap-5">
                        <x-ui.f-input name="brand" label="{{ __('Name used in the message') }}" required maxlength="60" :value="$brand" :hint="'Preview: “Hi Ellen, thanks for contacting '.$brand.'! …” The automatic reply never counts as first contact. Only a person does.'"/>
                    </div>
                </section>

                @if ($admin)
                    <div class="flex items-center gap-4 border-t border-line px-5 py-5 md:px-8">
                        <button type="submit" class="h-11 rounded-xl bg-accent px-6 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Save settings') }}</button>
                        <p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p>
                    </div>
                @endif
            </fieldset>
        </form>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[380px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('How escalation works') }}">
            <h2 class="{{ $h }}">{{ __('How escalation works') }}</h2>
            <ol class="mt-4 grid list-decimal gap-3 ps-5 text-[13.5px] text-ink-2">
                <li>{{ __('The clock starts when a lead is routed to an owner.') }}</li>
                <li>{{ __('A person records first contact (a call, a WhatsApp message, an email). The automatic reply does not count.') }}</li>
                <li><b class="text-ink">{{ __('Deadline missed:') }}</b> {{ __('the lead is marked missed and moved to the next best owner (region, segment, capacity). The CRM owner is updated, and the new owner and the manager are alerted.') }}</li>
                <li><b class="text-ink">{{ __('Missed again:') }}</b> {{ __('the manager is alerted a second time. A lead is never reassigned twice.') }}</li>
                <li>{{ __('A late contact still counts as contact, but the lead keeps its "missed" mark so reports stay honest.') }}</li>
            </ol>
            <p class="mt-6 border-t border-line pt-4 text-[12.5px] text-ink-3">{{ __('Checked every minute, and also whenever someone uses the app. Who is told at each step, and whether the lead moves, is set under') }} <a href="{{ route('alerts.edit') }}" class="underline">{{ __('Alerts') }}</a>.</p>
        </aside>
    </div>
</div>
@endsection
