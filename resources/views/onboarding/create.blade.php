@extends('auth.shell')
@section('title', $first ? 'Set up your workspace' : 'New workspace')

@section('form')
    <h1 class="text-[22px] font-semibold tracking-[-0.02em]">{{ $first ? 'Set up your workspace' : 'Create another workspace' }}</h1>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">A workspace holds your leads, owners, rules and connections. Your {{ $trialDays }}-day free trial starts now; no card is asked for.</p>
    <form method="post" action="{{ route('onboarding.store') }}" novalidate class="grid gap-4" x-data="busyForm" @submit="start" data-busy="Creating your workspace…">
        @csrf
        <x-ui.f-input name="name" label="Company or workspace name" required autofocus maxlength="120" hint="Up to 120 characters."/>
        <x-ui.f-select name="country" label="Country" required hint="Where your business is. It decides how phone numbers without a country code are read."><option value="">Choose…</option>@foreach ($countries as $code => $label)<option value="{{ $code }}" @selected(old('country') === $code)>{{ $label }}</option>@endforeach</x-ui.f-select>
        <x-ui.f-select name="timezone" label="Time zone" required x-data="zoneGuess" :data-chosen="old('timezone') ? '1' : '0'" hint="Used for times and business hours. We start from your device's time zone.">@foreach ($timezones as $tz)<option value="{{ $tz }}" @selected(old('timezone', 'UTC') === $tz)>{{ str_replace(['_', '/'], [' ', ' / '], $tz) }} (UTC{{ now($tz)->format('P') }})</option>@endforeach</x-ui.f-select>
        <x-ui.f-select name="business_type" label="What kind of business?" required><option value="">Choose…</option>@foreach (\App\Models\Workspace::BUSINESS_TYPES as $k => $label)<option value="{{ $k }}" @selected(old('business_type') === $k)>{{ $label }}</option>@endforeach</x-ui.f-select>
        <x-ui.f-select name="team_size" label="Team size" required><option value="">Choose…</option>@foreach (\App\Models\Workspace::TEAM_SIZES as $k => $label)<option value="{{ $k }}" @selected(old('team_size') === (string) $k)>{{ $label }}</option>@endforeach</x-ui.f-select>
        <x-ui.f-select name="primary_use_case" label="Main goal" required><option value="">Choose…</option>@foreach (\App\Models\Workspace::USE_CASES as $k => $label)<option value="{{ $k }}" @selected(old('primary_use_case') === $k)>{{ $label }}</option>@endforeach</x-ui.f-select>
        <label class="flex cursor-pointer items-start gap-2.5 text-[13.5px]"><input type="checkbox" name="sample_data" id="sample" value="1" class="mt-0.5 size-4 accent-[var(--accent)]" @checked(old('sample_data'))><span>Load sample leads so I can explore first <span class="text-ink-3">(clearly labelled, removable in one click)</span></span></label>
        <button class="h-11 w-full rounded-xl bg-accent text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]" type="submit">Create workspace</button>
        <p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> Required</p>
    </form>
    @unless ($first)<p class="mt-4 text-[13.5px]"><a href="{{ route('today') }}" class="text-accent hover:underline">Cancel</a></p>@endunless
    <form method="post" action="{{ route('logout') }}" class="mt-6 border-t border-line pt-4 text-[13px] text-ink-3">@csrf Signed in as <b class="font-medium text-ink-2">{{ auth()->user()->email }}</b>. Not you? <button type="submit" class="font-medium text-accent hover:underline">Sign out</button></form>
@endsection
