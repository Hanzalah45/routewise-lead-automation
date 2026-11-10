@extends('layouts.shell')
@section('title', 'Sign-in security')

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $btn = 'inline-flex h-10 items-center rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3';
    $main = 'h-10 rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]';
    $danger = 'h-10 rounded-xl border border-late/50 px-4 text-[13.5px] font-medium text-late transition hover:bg-late-soft';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Sign-in security</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">Ask for a code from an authenticator app after your password, so a stolen password alone is not enough.</p>
    </header>

    <section class="shrink-0 border-t border-line px-5 py-6 md:px-8" aria-label="Two-factor sign-in">
        <div class="flex flex-wrap items-center gap-3"><h2 class="text-[18px] font-semibold">Two-factor sign-in</h2><span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ $user->hasTwoFactor() ? 'bg-ok-soft text-ok' : 'bg-surface-3 text-ink-2' }}">{{ $user->hasTwoFactor() ? 'On' : 'Off' }}</span></div>

        @if ($codes)
            <div class="mt-4 max-w-xl rounded-2xl bg-warn-soft p-4" role="alert">
                <p class="text-[14px] font-semibold text-ink">Your recovery codes</p>
                <p class="mt-1 text-[13px] text-ink-2">Keep these somewhere safe, apart from your phone. Each works once if you lose your authenticator app. They are shown only now.</p>
                <ul class="clock mt-3 grid grid-cols-2 gap-1 text-[13.5px]" role="list">@foreach ($codes as $c)<li>{{ $c }}</li>@endforeach</ul>
            </div>
        @endif

        @if ($user->hasTwoFactor())
            <p class="mt-4 text-[14px] text-ink-2">Sign-in asks for a code from your app. You have <b class="text-ink">{{ $left }}</b> unused recovery {{ $left === 1 ? 'code' : 'codes' }}.</p>

            <form method="post" action="{{ route('security.regenerate') }}" novalidate class="mt-6 grid max-w-xl gap-3 sm:grid-cols-[1fr_auto] sm:items-end">@csrf
                <x-ui.f-input name="password" id="rg-pw" label="Password, to make new recovery codes" type="password" required autocomplete="current-password" maxlength="200"/>
                <button type="submit" class="{{ $btn }}">Make new recovery codes</button>
            </form>

            <div class="mt-8 max-w-xl border-t border-line pt-6">
                <h3 class="{{ $h }}">Turn off two-factor</h3>
                <p class="mt-1 text-[12.5px] text-ink-3">Sign-in will ask for your password only.</p>
                <form method="post" action="{{ route('security.disable') }}" novalidate class="mt-3 grid gap-3 sm:grid-cols-2">@csrf @method('DELETE')
                    <x-ui.f-input name="password" id="off-pw" label="Password" type="password" required autocomplete="current-password" maxlength="200"/>
                    <x-ui.f-input name="code" id="off-code" label="Code or recovery code" required autocomplete="one-time-code" maxlength="20"/>
                    <div class="sm:col-span-2"><button type="submit" class="{{ $danger }}">Turn off two-factor</button></div>
                </form>
            </div>
        @elseif ($enrolling)
            <ol class="mt-4 grid max-w-xl list-decimal gap-2 ps-5 text-[13.5px] text-ink-2">
                <li>In an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password, Authy), add an account by key.</li>
                <li>Enter this key: <span class="clock break-all font-semibold text-ink">{{ $secret }}</span> (time-based, 6 digits). On a phone you can also <a href="{{ $uri }}" class="text-accent hover:underline">open it in your app</a>.</li>
                <li>Type the 6 digits the app now shows, to finish.</li>
            </ol>
            <form method="post" action="{{ route('security.confirm') }}" novalidate class="mt-4 grid max-w-xs gap-3">@csrf
                <x-ui.f-input name="code" label="Code from your app" required inputmode="numeric" autocomplete="one-time-code" maxlength="10" placeholder="123456" autofocus/>
                <div><button type="submit" class="{{ $main }}">Turn on</button></div>
            </form>
            <p class="mt-3 text-[12.5px] text-ink-3">Nothing changes at sign-in until this step is done. Reloading this page keeps the same key.</p>
        @else
            <p class="mt-4 text-[14px] text-ink-2">Off. Anyone with your password can sign in.</p>
            <form method="post" action="{{ route('security.begin') }}" class="mt-4">@csrf<button type="submit" class="{{ $main }}">Set up two-factor sign-in</button></form>
        @endif
        @error('password')@if (! $user->hasTwoFactor())<p class="mt-2 text-[13px] text-late">{{ $message }}</p>@endif @enderror
    </section>

    <section class="shrink-0 border-t border-line px-5 py-6 md:px-8" aria-label="Download my data">
        <h2 class="text-[18px] font-semibold">Download my data</h2>
        <p class="mt-2 max-w-2xl text-[13.5px] text-ink-2">A JSON file of what is held about you as a person: your profile, the workspaces you belong to and your role in each, and the sign-in and security events recorded against your account. It never contains your password, authenticator key or recovery codes. Leads and calls belong to the workspace, and its admins export those.</p>
        <form method="post" action="{{ route('account.export') }}" novalidate class="mt-4 grid max-w-xl gap-3 sm:grid-cols-[1fr_auto] sm:items-end">@csrf
            <x-ui.f-input name="export_password" id="ex-pw" label="Password" type="password" required autocomplete="current-password" maxlength="200"/>
            <button type="submit" class="{{ $btn }}">Download</button>
        </form>
    </section>
</div>
@endsection
