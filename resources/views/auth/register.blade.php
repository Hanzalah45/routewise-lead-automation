@extends('layouts.guest')
@section('title', __('Create your account'))

@section('content')
    <h1 class="text-[22px] font-semibold tracking-[-0.02em]">{{ __('Create your account') }}</h1>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">Start a {{ config('routewise.trial_days') }}-day free trial. No card is asked for.</p>
    <form method="post" action="{{ route('register.store') }}" novalidate class="grid gap-4" x-data="busyForm" @submit="start" data-busy="Creating your account…">
        @csrf
        <x-ui.field name="name" label="{{ __('Your name') }}" :value="old('name')" autocomplete="name" :autofocus="true" minlength="2" maxlength="120"/>
        <x-ui.field name="email" label="{{ __('Email') }}" type="email" :value="old('email', request('email'))" autocomplete="email"/>
        <x-ui.field name="password" label="{{ __('Password') }}" type="password" autocomplete="new-password" minlength="10" hint="{{ __('10 to 72 characters, with at least one letter and one number.') }}"/>
        <x-ui.field name="password_confirmation" label="{{ __('Repeat the password') }}" type="password" autocomplete="new-password"/>
        <div>
            <label class="flex items-start gap-2.5 text-[13.5px] text-ink-2"><input type="checkbox" name="terms" id="terms" value="1" required @checked(old('terms')) class="mt-0.5 size-4 rounded border-line-strong accent-[var(--accent)]"><span>{{ __('I agree to the') }} <a href="{{ url('/terms') }}" target="_blank" rel="noopener" class="font-medium text-accent hover:underline">{{ __('terms') }}</a> {{ __('and the') }} <a href="{{ url('/privacy') }}" target="_blank" rel="noopener" class="font-medium text-accent hover:underline">{{ __('privacy policy') }}</a>. <span class="text-late" aria-hidden="true">*</span></span></label>
            @error('terms')<p class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
        </div>
        <x-ui.button>{{ __('Create account') }}</x-ui.button>
        <p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p>
    </form>
    <p class="mt-6 text-[13.5px] text-ink-2">{{ __('Already have an account?') }} <a href="{{ route('login') }}" class="font-medium text-accent hover:underline">{{ __('Sign in') }}</a></p>
@endsection
