@extends('layouts.guest')
@section('title', 'Choose a new password')

@section('content')
    <h2 class="text-[22px] font-semibold tracking-[-0.02em]">Choose a new password</h2>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">At least 10 characters, with letters and numbers.</p>
    <form method="post" action="{{ route('password.update') }}" novalidate class="grid gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-ui.field name="email" label="Email" type="email" :value="old('email', $email)" autocomplete="username"/>
        <x-ui.field name="password" label="New password" type="password" autocomplete="new-password" minlength="10" :autofocus="true"/>
        <x-ui.field name="password_confirmation" label="Repeat it" type="password" autocomplete="new-password"/>
        <x-ui.button>Change password</x-ui.button>
    </form>
@endsection
