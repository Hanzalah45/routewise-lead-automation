@extends('layouts.guest')
@section('title', __('Two-step code'))

@section('content')
    <h1 class="text-[22px] font-semibold tracking-[-0.02em]">{{ __('Enter your code') }}</h1>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">{{ __('Open your authenticator app and type the 6 digits it shows for HizFlow. Lost your phone? Use one of your recovery codes instead.') }}</p>
    <form method="post" action="{{ route('two-factor.verify') }}" novalidate class="grid gap-4" x-data="busyForm" @submit="start" data-busy="Checking…">
        @csrf
        <x-ui.field name="code" label="{{ __('Code') }}" autocomplete="one-time-code" inputmode="text" autocapitalize="none" spellcheck="false" maxlength="40" :autofocus="true" hint="{{ __('6 digits from your app, or a recovery code such as abcd-123456.') }}"/>
        <x-ui.button>{{ __('Continue') }}</x-ui.button>
        <p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p>
    </form>
    <p class="mt-6 text-[13.5px]"><a href="{{ route('login') }}" class="font-medium text-accent hover:underline">{{ __('Back to sign in') }}</a></p>
@endsection
