@extends('auth.shell')
@section('title', 'Invitation')

@section('form')
    <h2 class="text-[22px] font-semibold tracking-[-0.02em]">This invitation cannot be used</h2>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">The link may have expired, been revoked, or already been used. Ask the person who invited you to send a new one.</p>
    <a class="inline-flex h-11 w-full items-center justify-center rounded-xl bg-accent text-[14.5px] font-medium text-accent-ink transition hover:opacity-90" href="{{ route('login') }}">Go to sign in</a>
@endsection
