@extends('layouts.guest')
@section('title', 'Two-factor code')

@section('content')
    <h2 class="text-[22px] font-semibold tracking-[-0.02em]">Enter your code</h2>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">Open your authenticator app and type the 6 digits it shows for Routewise. Lost your phone? Use one of your recovery codes instead.</p>
    <form method="post" action="{{ route('two-factor.verify') }}" novalidate class="grid gap-4" x-data="busyForm" @submit="start" data-busy="Checking…">
        @csrf
        <x-ui.field name="code" label="Code" autocomplete="one-time-code" inputmode="text" autocapitalize="none" spellcheck="false" maxlength="40" :autofocus="true" hint="6 digits from your app, or a recovery code such as abcd-123456."/>
        <x-ui.button>Continue</x-ui.button>
    </form>
    <p class="mt-6 text-[13.5px]"><a href="{{ route('login') }}" class="font-medium text-accent hover:underline">Back to sign in</a></p>
@endsection
