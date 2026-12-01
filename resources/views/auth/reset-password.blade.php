@extends('layouts.guest')
@section('title', __('Choose a new password'))

@section('content')
    <h1 class="text-[22px] font-semibold tracking-[-0.02em]">{{ __('Choose a new password') }}</h1>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">{{ __('10 to 72 characters, with at least one letter and one number.') }}</p>
    <form method="post" action="{{ route('password.update') }}" novalidate class="grid gap-4" x-data="busyForm" @submit="start" data-busy="Changing…">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-ui.field name="email" label="{{ __('Email') }}" type="email" :value="old('email', $email)" autocomplete="username"/>
        <x-ui.field name="password" label="{{ __('New password') }}" type="password" autocomplete="new-password" minlength="10" :autofocus="true"/>
        <x-ui.field name="password_confirmation" label="{{ __('Repeat it') }}" type="password" autocomplete="new-password"/>
        <x-ui.button>{{ __('Change password') }}</x-ui.button>
        <p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p>
    </form>
    <p class="mt-6 text-[13.5px] text-ink-2">{{ __('Link not working?') }} <a href="{{ route('password.request') }}" class="font-medium text-accent hover:underline">{{ __('Ask for a new one') }}</a> · <a href="{{ route('login') }}" class="font-medium text-accent hover:underline">{{ __('Back to sign in') }}</a></p>
@endsection
