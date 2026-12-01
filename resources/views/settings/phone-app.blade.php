@extends('layouts.shell')
@section('title', __('Phone app'))

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Phone app') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Put HizFlow on your home screen so it opens like an app, full screen, with its own icon. There is nothing to download from a store. It is the same HizFlow, just easier to reach when a new lead arrives.') }}</p>
    </header>

    <div class="max-w-2xl border-t border-line px-5 py-6 md:px-8">
        <button type="button" data-install-button hidden class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Install HizFlow') }}</button>
        <p data-install-done hidden class="rounded-xl bg-ok-soft px-4 py-3 text-[13.5px] text-ok" role="status">{{ __('HizFlow is running as an app on this device.') }}</p>

        <h2 class="mt-2 text-[15px] font-semibold">{{ __('How to install') }}</h2>
        <ol class="mt-2 list-decimal space-y-2 ps-5 text-[13.5px] text-ink-2">
            <li><b>{{ __('Android (Chrome):') }}</b> {{ __('press the Install button above if it shows, or open the menu and choose "Install app" or "Add to Home screen".') }}</li>
            <li><b>{{ __('iPhone and iPad (Safari):') }}</b> {{ __('press the Share button, then "Add to Home Screen".') }}</li>
            <li><b>{{ __('Computer (Chrome or Edge):') }}</b> {{ __('press the install icon at the right end of the address bar.') }}</li>
        </ol>
        <p class="mt-3 text-[12.5px] text-ink-3">{{ __('The Install button only appears in browsers that allow it, and only on a secure (https) address.') }}</p>

        <h2 class="mt-8 text-[15px] font-semibold">{{ __('What it does not do') }}</h2>
        <ul class="mt-2 list-disc space-y-1.5 ps-5 text-[13.5px] text-ink-2">
            <li>{{ __('It works only with a connection. Offline, it shows a short "you are offline" page. HizFlow keeps no lead data on the phone, so a lost phone shows nothing.') }}</li>
            <li>{{ __('It does not send push notifications to the phone yet. Alerts still arrive by email and Slack, as set in My alerts.') }}</li>
        </ul>
    </div>
</div>
@endsection
