@extends('layouts.guest')
@section('title', __('Reset your password'))

@section('content')
    <h1 class="text-[22px] font-semibold tracking-[-0.02em]">{{ __('Forgot your password?') }}</h1>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">{{ __('Enter your email and we will send a link to choose a new one.') }}</p>
    <form method="post" action="{{ route('password.email') }}" novalidate class="grid gap-4" x-data="busyForm" @submit="start" data-busy="Sending…">
        @csrf
        <x-ui.field name="email" label="{{ __('Email') }}" type="email" :value="old('email')" autocomplete="email" :autofocus="true"/>
        <x-ui.button>{{ __('Send reset link') }}</x-ui.button>
        <p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p>
    </form>
    <p class="mt-6 text-[13.5px]"><a href="{{ route('login') }}" class="font-medium text-accent hover:underline">{{ __('Back to sign in') }}</a></p>
@endsection
