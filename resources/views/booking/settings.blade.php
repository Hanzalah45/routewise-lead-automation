@extends('layouts.shell')
@section('title', 'Booking page')

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Booking page</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">A page where a customer picks a free time for a visit or call. They get a confirmation and a reminder by email and can cancel with a link. You are told about every booking, and a customer who does not turn up gets a follow-up task. Times you are already booked for are never offered again.</p>
    </header>

    <form method="post" action="{{ route('booking.save') }}" novalidate class="max-w-xl border-t border-line px-5 py-6 md:px-8">@csrf @method('PUT')
        <div class="flex flex-col gap-5">
            <label class="flex items-start gap-3 text-[14px]"><input type="checkbox" name="enabled" value="1" class="mt-1 h-5 w-5" @checked(old('enabled', $s->enabled() ? 1 : 0))><span><b>Open the booking page</b><span class="block text-[12.5px] text-ink-3">Off by default. While it is off the link shows "not available".</span></span></label>
            @error('hours')<p class="text-[12.5px] text-late">{{ $message }}</p>@enderror

            <div class="rounded-xl bg-surface-2 px-4 py-3 text-[13px] text-ink-2">Your booking link: <a href="{{ $url }}" target="_blank" rel="noopener" class="break-all font-medium text-accent underline">{{ $url }}</a><span class="mt-1 block text-ink-3">Put this link on your website, in your Google profile or in a message.</span></div>

            <x-ui.f-input name="title" label="What are they booking?" :value="$s->title()" maxlength="80" required hint="For example Free quote visit or Phone consultation."/>
            <x-ui.f-area name="intro" label="Short note for the customer (optional)" rows="3" :value="$s->intro()" maxlength="400"/>
            <x-ui.f-input name="where" label="Place or video link (optional)" :value="$s->where()" maxlength="150" hint="Shown to the customer in the confirmation. For a visit at their home you can write that."/>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <x-ui.f-select name="minutes" label="Length" required>@foreach (\App\Models\Meeting::MINUTES as $m)<option value="{{ $m }}" @selected((int) old('minutes', $s->minutes()) === $m)>{{ $m }} minutes</option>@endforeach</x-ui.f-select>
                <x-ui.f-select name="notice_hours" label="Earliest booking" required hint="How soon from now a customer may book.">@foreach (\App\Services\Booking\BookingSettings::NOTICE_HOURS as $h)<option value="{{ $h }}" @selected((int) old('notice_hours', $s->noticeHours()) === $h)>{{ $h }} {{ $h === 1 ? 'hour' : 'hours' }} ahead</option>@endforeach</x-ui.f-select>
                <x-ui.f-select name="days_ahead" label="How far ahead" required>@foreach (\App\Services\Booking\BookingSettings::DAYS_AHEAD as $d)<option value="{{ $d }}" @selected((int) old('days_ahead', $s->daysAhead()) === $d)>{{ $d }} days</option>@endforeach</x-ui.f-select>
                <x-ui.f-select name="capacity" label="Visits at the same time" required hint="How many people can take a visit at once.">@for ($c = 1; $c <= \App\Services\Booking\BookingSettings::MAX_CAPACITY; $c++)<option value="{{ $c }}" @selected((int) old('capacity', $s->capacity()) === $c)>{{ $c }}</option>@endfor</x-ui.f-select>
            </div>

            <fieldset>
                <legend class="mb-1.5 text-[13px] font-medium text-ink-2">Opening hours</legend>
                <p class="mb-3 text-[12.5px] text-ink-3">In your workspace time. Closed days you set for reply timers (holidays) are never offered.</p>
                @php $hours = $s->hours(); @endphp
                <div class="flex flex-col gap-2">
                    @foreach (\App\Services\Booking\BookingSettings::DAYS as $key => $label)
                        @php $row = $hours[$key]; $on = (bool) old("hours.$key.on", $row ? 1 : 0); @endphp
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-line px-3 py-2">
                            <label class="flex w-32 items-center gap-2 text-[14px]"><input type="checkbox" name="hours[{{ $key }}][on]" value="1" class="h-5 w-5" @checked($on)>{{ $label }}</label>
                            <span class="flex items-center gap-2"><input type="time" name="hours[{{ $key }}][open]" value="{{ old("hours.$key.open", $row[0] ?? '09:00') }}" aria-label="{{ $label }} opens" class="h-10 rounded-lg border border-line bg-surface px-2 text-[14px]"> to <input type="time" name="hours[{{ $key }}][close]" value="{{ old("hours.$key.close", $row[1] ?? '17:00') }}" aria-label="{{ $label }} closes" class="h-10 rounded-lg border border-line bg-surface px-2 text-[14px]"></span>
                            @error("hours.$key.open")<p class="w-full text-[12.5px] text-late">{{ $message }}</p>@enderror
                            @error("hours.$key.close")<p class="w-full text-[12.5px] text-late">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
            </fieldset>
        </div>
        <div class="mt-6 flex items-center gap-3">
            <button type="submit" class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">Save</button>
            <a href="{{ route('settings.hub') }}" class="text-[13.5px] text-ink-3 hover:text-ink">Cancel</a>
        </div>
    </form>
</div>
@endsection
