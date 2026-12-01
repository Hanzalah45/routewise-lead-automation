@extends('layouts.guest')
@section('title', __('Sign in'))

@section('content')
    @if (config('routewise.public_demo'))
        <h1 class="text-[22px] font-semibold tracking-[-0.02em]">{{ __('Try the demo') }}</h1>
        <p class="mt-1 mb-6 text-[14px] text-ink-2">{{ __('Opens an agent session in a sample workspace. No sign-up, nothing to type.') }}</p>
        <form method="post" action="{{ route('demo.login') }}">
            @csrf
            <x-ui.button>{{ __('Enter the demo workspace') }}</x-ui.button>
        </form>
        <ul class="mt-6 grid gap-1.5 text-[12.5px] text-ink-3">
            <li>{{ __('Synthetic leads only. Please do not enter real personal data.') }}</li>
            <li>{{ __('The CRM is a bundled mock and notifications are only recorded.') }}</li>
            <li>{{ __('Data resets daily. The first load after a quiet spell can take about a minute.') }}</li>
        </ul>
    @else
        <h1 class="text-[22px] font-semibold tracking-[-0.02em]">{{ __('Sign in') }}</h1>
        <p class="mt-1 mb-6 text-[14px] text-ink-2">{{ __('Use your workspace account to continue.') }}</p>
        <form method="post" action="{{ route('login.attempt') }}" novalidate class="grid gap-4" x-data="loginFill" @submit="lock">
            @csrf
            <x-ui.field name="email" label="{{ __('Email') }}" type="email" :value="old('email', request('email'))" autocomplete="username" :autofocus="true"/>
            <x-ui.field name="password" label="{{ __('Password') }}" type="password" autocomplete="current-password"/>
            <label class="flex items-center gap-2.5 text-[13.5px] text-ink-2"><input type="checkbox" name="remember" id="remember" value="1" class="size-4 rounded border-line-strong accent-[var(--accent)]">{{ __('Keep me signed in') }}</label>
            <x-ui.button>{{ __('Sign in') }}</x-ui.button>
            <p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p>

            @if (app()->environment('local'))
                <div class="mt-3 border-t border-line pt-4">
                    <p class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Local demo accounts') }}</p>
                    <div class="mt-2 grid gap-1.5">
                        <button type="button" data-fill="admin@routewise.test" @click="fill" class="flex items-center justify-between gap-3 rounded-lg border border-line px-3 py-2 text-start text-[13px] transition hover:bg-surface-2"><span><strong class="font-medium">{{ __('Admin') }}</strong> {{ __('· rules, owners, secrets') }}</span><span class="clock text-[12px] text-ink-3">admin@routewise.test</span></button>
                        <button type="button" data-fill="agent@routewise.test" @click="fill" class="flex items-center justify-between gap-3 rounded-lg border border-line px-3 py-2 text-start text-[13px] transition hover:bg-surface-2"><span><strong class="font-medium">{{ __('Agent') }}</strong> {{ __('· retry, reassign') }}</span><span class="clock text-[12px] text-ink-3">agent@routewise.test</span></button>
                    </div>
                    <p class="mt-2 text-[12px] text-ink-3">{{ __('Seeded for local development only.') }}</p>
                </div>
            @endif
        </form>
        <p class="mt-6 text-[13.5px] text-ink-2">
            <a href="{{ route('password.request') }}" class="font-medium text-accent hover:underline">{{ __('Forgot your password?') }}</a>
            @if (config('routewise.signup_enabled'))<span class="mx-1.5 text-ink-3">·</span><a href="{{ route('register') }}" class="font-medium text-accent hover:underline">{{ __('Start a free trial') }}</a>@endif
        </p>
    @endif
@endsection
