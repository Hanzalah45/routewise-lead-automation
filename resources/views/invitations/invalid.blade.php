@extends('auth.shell')
@section('title', __('Invitation'))

@section('form')
    <h1 class="text-[22px] font-semibold tracking-[-0.02em]">{{ __('This invitation cannot be used') }}</h1>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">{{ __('The link may have expired, been revoked, or already been used. Ask the person who invited you to send a new one.') }}</p>
    <a class="inline-flex h-11 w-full items-center justify-center rounded-xl bg-accent text-[14.5px] font-medium text-accent-ink transition hover:opacity-90" href="{{ route('login') }}">{{ __('Go to sign in') }}</a>
@endsection
