@extends('layouts.guest')
@section('title', 'Choose a new password')

@section('content')
    <h1 class="text-[22px] font-semibold tracking-[-0.02em]">Choose a new password</h1>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">10 to 72 characters, with at least one letter and one number.</p>
    <form method="post" action="{{ route('password.update') }}" novalidate class="grid gap-4" x-data="busyForm" @submit="start" data-busy="Changing…">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-ui.field name="email" label="Email" type="email" :value="old('email', $email)" autocomplete="username"/>
        <x-ui.field name="password" label="New password" type="password" autocomplete="new-password" minlength="10" :autofocus="true"/>
        <x-ui.field name="password_confirmation" label="Repeat it" type="password" autocomplete="new-password"/>
        <x-ui.button>Change password</x-ui.button>
        <p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> Required</p>
    </form>
    <p class="mt-6 text-[13.5px] text-ink-2">Link not working? <a href="{{ route('password.request') }}" class="font-medium text-accent hover:underline">Ask for a new one</a> · <a href="{{ route('login') }}" class="font-medium text-accent hover:underline">Back to sign in</a></p>
@endsection
