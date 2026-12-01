@extends('layouts.shell')
@section('title', __('Security'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $btn = 'inline-flex h-10 items-center rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3';
    $main = 'h-10 rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]';
    $danger = 'h-10 rounded-xl border border-late/50 px-4 text-[13.5px] font-medium text-late transition hover:bg-late-soft';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Security') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Your password and a second step at sign-in. Only you see this page.') }}</p>
    </header>

    <section class="shrink-0 border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Your details') }}">
        <h2 class="text-[18px] font-semibold">{{ __('Your details') }}</h2>
        <p class="mt-1 max-w-2xl text-[13.5px] text-ink-2">{{ __('The name your teammates see. Your sign-in email is') }} <b class="font-medium text-ink">{{ $user->email }}</b>.</p>
        <form method="post" action="{{ route('account.profile') }}" novalidate class="mt-4 grid max-w-xl gap-3 sm:grid-cols-[1fr_auto] sm:items-end" x-data="busyForm" @submit="start" data-busy="Saving…">@csrf @method('PUT')
            <x-ui.f-input name="profile_name" id="pf-name" label="{{ __('Your name') }}" required minlength="2" maxlength="120" :value="$user->name" autocomplete="name"/>
            <button type="submit" class="{{ $btn }}">{{ __('Save name') }}</button>
        </form>
        <h3 class="mt-8 text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Change your sign-in email') }}</h3>
        <p class="mt-1 max-w-2xl text-[12.5px] text-ink-3">{{ __('We send a link to the new address. Until you open it, you cannot use the app.') }}</p>
        <form method="post" action="{{ route('account.email') }}" novalidate class="mt-3 grid max-w-xl gap-3 sm:grid-cols-2" x-data="busyForm" @submit="start" data-busy="Sending…">@csrf @method('PUT')
            <x-ui.f-input name="new_email" id="ne-email" label="{{ __('New email') }}" type="email" required maxlength="190" autocomplete="off"/>
            <x-ui.f-input name="email_password" id="ne-pw" label="{{ __('Your password') }}" type="password" required autocomplete="current-password" maxlength="200"/>
            <div class="sm:col-span-2"><button type="submit" class="{{ $btn }}">{{ __('Change email') }}</button></div>
        </form>
    </section>

    <section class="shrink-0 border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Password') }}">
        <h2 class="text-[18px] font-semibold">{{ __('Password') }}</h2>
        <p class="mt-1 max-w-2xl text-[13.5px] text-ink-2">{{ __('Choose a new password. Every other device you are signed in on is signed out.') }}</p>
        <form method="post" action="{{ route('security.password') }}" novalidate class="mt-4 grid max-w-xl gap-3 sm:grid-cols-2" x-data="busyForm" @submit="start" data-busy="Changing…">@csrf @method('PUT')
            <div class="sm:col-span-2"><x-ui.f-input name="current_password" id="cp-pw" label="{{ __('Current password') }}" type="password" required autocomplete="current-password" maxlength="200"/></div>
            <x-ui.f-input name="new_password" id="np-pw" label="{{ __('New password') }}" type="password" required autocomplete="new-password" minlength="10" maxlength="72" hint="{{ __('10 to 72 characters, with at least one letter and one number.') }}"/>
            <x-ui.f-input name="new_password_confirmation" id="np-pw2" label="{{ __('Repeat the new password') }}" type="password" required autocomplete="new-password" minlength="10" maxlength="72"/>
            <div class="sm:col-span-2"><button type="submit" class="{{ $btn }}">{{ __('Change password') }}</button></div>
        </form>
    </section>

    <section class="shrink-0 border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Two-step sign-in') }}">
        <div class="flex flex-wrap items-center gap-3"><h2 class="text-[18px] font-semibold">{{ __('Two-step sign-in') }}</h2><span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ $user->hasTwoFactor() ? 'bg-ok-soft text-ok' : 'bg-surface-3 text-ink-2' }}">{{ $user->hasTwoFactor() ? 'On' : 'Off' }}</span></div>
        <p class="mt-1 max-w-2xl text-[13.5px] text-ink-2">{{ __('After your password, ask for a code from an authenticator app, so a stolen password alone is not enough.') }}</p>

        @if ($codes)
            <div class="mt-4 max-w-xl rounded-2xl bg-warn-soft p-4" role="alert">
                <p class="text-[14px] font-semibold text-ink">{{ __('Your recovery codes') }}</p>
                <p class="mt-1 text-[13px] text-ink-2">{{ __('Keep these somewhere safe, apart from your phone. Each works once if you lose your authenticator app.') }} <b>{{ __('They are shown only now') }}</b>{{ __(': copy them before you leave this page.') }}</p>
                <ul id="recovery-codes" class="clock mt-3 grid grid-cols-2 gap-1 text-[13.5px]" role="list">@foreach ($codes as $c)<li>{{ $c }}</li>@endforeach</ul>
                <div class="mt-3" x-data="copyBtn" data-target="recovery-codes"><button type="button" @click="copy" class="{{ $btn }}" x-text="label">{{ __('Copy the codes') }}</button></div>
            </div>
        @endif

        @if ($user->hasTwoFactor())
            <p class="mt-4 text-[14px] text-ink-2">{{ __('Sign-in asks for a code from your app. You have') }} <b class="text-ink">{{ $left }}</b> unused recovery {{ $left === 1 ? 'code' : 'codes' }}.</p>

            <form method="post" action="{{ route('security.regenerate') }}" novalidate class="mt-6 grid max-w-xl gap-3 sm:grid-cols-[1fr_auto] sm:items-end" x-data="busyForm" @submit="start" data-busy="Working…">@csrf
                <x-ui.f-input name="regen_password" id="rg-pw" label="{{ __('Password, to make new recovery codes') }}" type="password" required autocomplete="current-password" maxlength="200"/>
                <button type="submit" class="{{ $btn }}">{{ __('Make new recovery codes') }}</button>
            </form>

            <div class="mt-8 max-w-xl border-t border-line pt-6">
                <h3 class="{{ $h }}">{{ __('Turn off two-step sign-in') }}</h3>
                <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Sign-in will ask for your password only.') }}</p>
                <form method="post" action="{{ route('security.disable') }}" novalidate class="mt-3 grid gap-3 sm:grid-cols-2">@csrf @method('DELETE')
                    <x-ui.f-input name="off_password" id="off-pw" label="{{ __('Password') }}" type="password" required autocomplete="current-password" maxlength="200"/>
                    <x-ui.f-input name="code" id="off-code" label="{{ __('Code or recovery code') }}" required autocomplete="one-time-code" maxlength="40" hint="{{ __('6 digits, or a recovery code.') }}"/>
                    <div class="sm:col-span-2"><button type="submit" class="{{ $danger }}">{{ __('Turn off two-step sign-in') }}</button></div>
                </form>
            </div>
        @elseif ($enrolling)
            <ol class="mt-4 grid max-w-xl list-decimal gap-2 ps-5 text-[13.5px] text-ink-2">
                <li>{{ __('In an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password, Authy), add an account by key.') }}</li>
                <li>{{ __('Enter this key:') }} <span id="totp-key" class="clock break-all font-semibold text-ink">{{ $secret }}</span> {{ __('(time-based, 6 digits). On a phone you can also') }} <a href="{{ $uri }}" class="text-accent hover:underline">{{ __('open it in your app') }}</a>.
                    <span class="mt-2 block" x-data="copyBtn" data-target="totp-key"><button type="button" @click="copy" class="{{ $btn }} h-9" x-text="label">{{ __('Copy the key') }}</button></span></li>
                <li>{{ __('Type the 6 digits the app now shows, to finish.') }}</li>
            </ol>
            <form method="post" action="{{ route('security.confirm') }}" novalidate class="mt-4 grid max-w-xs gap-3" x-data="busyForm" @submit="start" data-busy="Checking…">@csrf
                <x-ui.f-input name="code" label="{{ __('Code from your app') }}" required inputmode="numeric" autocomplete="one-time-code" maxlength="20" placeholder="123456" autofocus/>
                <div><button type="submit" class="{{ $main }}">{{ __('Turn on') }}</button></div>
            </form>
            <p class="mt-3 text-[12.5px] text-ink-3">{{ __('Nothing changes at sign-in until this step is done. Reloading this page keeps the same key.') }}</p>
        @else
            <p class="mt-4 text-[14px] text-ink-2">{{ __('Off. Anyone with your password can sign in.') }}</p>
            <form method="post" action="{{ route('security.begin') }}" novalidate class="mt-4 grid max-w-xl gap-3 sm:grid-cols-[1fr_auto] sm:items-end">@csrf
                <x-ui.f-input name="begin_password" id="bg-pw" label="{{ __('Your password') }}" type="password" required autocomplete="current-password" maxlength="200"/>
                <button type="submit" class="{{ $main }}">{{ __('Set up two-step sign-in') }}</button>
            </form>
        @endif
    </section>

    <section class="shrink-0 border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Download my data') }}">
        <h2 class="text-[18px] font-semibold">{{ __('Download my data') }}</h2>
        <p class="mt-2 max-w-2xl text-[13.5px] text-ink-2">{{ __('A JSON file of what is held about you as a person: your profile, the workspaces you belong to and your role in each, and the sign-in and security events recorded against your account. It never contains your password, authenticator key or recovery codes. Leads and calls belong to the workspace, and its admins export those.') }}</p>
        <form method="post" action="{{ route('account.export') }}" novalidate class="mt-4 grid max-w-xl gap-3 sm:grid-cols-[1fr_auto] sm:items-end">@csrf
            <x-ui.f-input name="export_password" id="ex-pw" label="{{ __('Password') }}" type="password" required autocomplete="current-password" maxlength="200"/>
            <button type="submit" class="{{ $btn }}">{{ __('Download') }}</button>
        </form>
    </section>
</div>
@endsection
