@extends('layouts.shell')
@section('title', __('My calendar'))

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('My calendar') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Show your HizFlow meetings in Google Calendar, Outlook or Apple Calendar. You add one private address there once, and your calendar keeps itself up to date: new, moved and cancelled meetings appear on their own. It is read only; changes you make in your calendar do not come back to HizFlow.') }}</p>
    </header>

    <div class="max-w-2xl border-t border-line px-5 py-6 md:px-8">
        @if ($url)
            <div class="rounded-xl border border-line-strong bg-surface-2 px-4 py-4" role="status">
                <p class="text-[14px] font-medium">{{ __('Your private calendar address') }}</p>
                <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Copy it now. For your safety it is shown only this once; if you lose it, make a new one.') }}</p>
                <input type="text" readonly value="{{ $url }}" aria-label="{{ __('Your private calendar address') }}" class="mt-3 h-11 select-all w-full rounded-lg border border-line bg-surface px-3 font-mono text-[13px]">
            </div>
        @endif

        @if (session('status'))<p class="mb-4 rounded-xl bg-ok-soft px-4 py-3 text-[13.5px] text-ok" role="status">{{ session('status') }}</p>@endif

        @if ($feed)
            <p class="mt-5 text-[14px]">{{ __('Your calendar address is') }} <b>{{ __('on') }}</b>@if ($feed->last_used_at), last read {{ $feed->last_used_at->diffForHumans() }}@else, not read yet{{ '' }}@endif. Made {{ $feed->created_at->format('j M Y') }}.</p>
            <div class="mt-4 flex flex-wrap gap-3">
                <form method="post" action="{{ route('calendar.create') }}">@csrf<button type="submit" class="h-11 rounded-xl border border-line-strong px-5 text-[14px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Make a new address') }}</button></form>
                <form method="post" action="{{ route('calendar.destroy') }}">@csrf @method('DELETE')<button type="submit" class="h-11 rounded-xl border border-line-strong px-5 text-[14px] font-medium text-late transition hover:bg-surface-3">{{ __('Switch it off') }}</button></form>
            </div>
            <p class="mt-2 text-[12.5px] text-ink-3">{{ __('A new address stops the old one working, so remove the old calendar from your calendar app and add the new one.') }}</p>
        @else
            <p class="mt-5 text-[14px]">{{ __('You have no calendar address yet.') }}</p>
            <form method="post" action="{{ route('calendar.create') }}" class="mt-4">@csrf<button type="submit" class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Make my calendar address') }}</button></form>
        @endif

        <h2 class="mt-8 text-[15px] font-semibold">{{ __('How to add it') }}</h2>
        <ol class="mt-2 list-decimal space-y-1.5 ps-5 text-[13.5px] text-ink-2">
            <li><b>{{ __('Google Calendar') }}</b> {{ __('(on a computer): Other calendars, plus sign, From URL, paste the address.') }}</li>
            <li><b>{{ __('Outlook') }}</b>{{ __(': Add calendar, Subscribe from web, paste the address.') }}</li>
            <li><b>{{ __('Apple Calendar') }}</b>{{ __(': File, New Calendar Subscription, paste the address.') }}</li>
        </ol>
        <h2 class="mt-6 text-[15px] font-semibold">{{ __('Good to know') }}</h2>
        <ul class="mt-2 list-disc space-y-1.5 ps-5 text-[13.5px] text-ink-2">
            <li>{{ __('You see the meetings you are allowed to open in HizFlow: the same ones as in the app. It has the meeting name, the person\'s name, the place and the time. It has no phone numbers or email addresses.') }}</li>
            <li>{{ __('It shows the last 7 days and the next 90 days. Calendar apps refresh by themselves, often only every few hours (Google can take up to a day).') }}</li>
            <li>{{ __('Anyone who has the address can read your meetings. Do not share it. Your calendar company will also keep a copy of what it reads.') }}</li>
        </ul>
    </div>
</div>
@endsection
