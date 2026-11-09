@extends('layouts.guest')
@section('title', 'Create your account')

@section('content')
    <h2 class="text-[22px] font-semibold tracking-[-0.02em]">Create your account</h2>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">Start a {{ config('routewise.trial_days') }}-day free trial. No card is asked for.</p>
    <form method="post" action="{{ route('register.store') }}" novalidate class="grid gap-4">
        @csrf
        <x-ui.field name="name" label="Your name" :value="old('name')" autocomplete="name" :autofocus="true" maxlength="120"/>
        <x-ui.field name="email" label="Work email" type="email" :value="old('email')" autocomplete="email"/>
        <x-ui.field name="password" label="Password" type="password" autocomplete="new-password" minlength="10" hint="At least 10 characters, with letters and numbers."/>
        <x-ui.field name="password_confirmation" label="Repeat the password" type="password" autocomplete="new-password"/>
        <div>
            <label class="flex items-start gap-2.5 text-[13.5px] text-ink-2"><input type="checkbox" name="terms" id="terms" value="1" required class="mt-0.5 size-4 rounded border-line-strong accent-[var(--accent)]"><span>I agree to the <a href="{{ url('/terms') }}" target="_blank" rel="noopener" class="font-medium text-accent hover:underline">terms</a> and the <a href="{{ url('/privacy') }}" target="_blank" rel="noopener" class="font-medium text-accent hover:underline">privacy policy</a>.</span></label>
            @error('terms')<p class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
        </div>
        <x-ui.button>Create account</x-ui.button>
    </form>
    <p class="mt-6 text-[13.5px] text-ink-2">Already have an account? <a href="{{ route('login') }}" class="font-medium text-accent hover:underline">Sign in</a></p>
@endsection
