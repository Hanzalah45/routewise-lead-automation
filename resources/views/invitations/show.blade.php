@extends('auth.shell')
@section('title', __('Invitation'))

@section('form')
    <h1 class="text-[22px] font-semibold tracking-[-0.02em]">Join {{ $invitation->workspace->name }}</h1>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">{{ $invitation->inviter?->name ?? 'Someone' }} invited <b class="text-ink">{{ $invitation->email }}</b> {{ __('as') }} <b class="text-ink">{{ \App\Support\Roles::label($invitation->role) }}</b>.</p>
    @if (! $matches)
        <p class="mb-4 rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-warn" role="alert">{{ __('You are signed in as') }} <b>{{ auth()->user()->email }}</b>{{ __(', but this invitation was sent to a different address. Sign out and use the invited address.') }}</p>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="h-11 w-full rounded-xl border border-line-strong text-[14.5px] font-medium text-ink-2 transition hover:bg-surface-3" type="submit">{{ __('Sign out') }}</button></form>
    @elseif (! $verified)
        <p class="mb-4 rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-warn" role="alert">{{ __('Verify your email address first, then open this link again.') }}</p>
        <a class="inline-flex h-11 w-full items-center justify-center rounded-xl bg-accent text-[14.5px] font-medium text-accent-ink transition hover:opacity-90" href="{{ route('verification.notice') }}">{{ __('Verify email') }}</a>
    @else
        <form method="post" action="{{ route('invitations.accept', $token) }}" x-data="busyForm" @submit="start" data-busy="Joining…">@csrf<button class="h-11 w-full rounded-xl bg-accent text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]" type="submit">{{ __('Accept and join') }}</button></form>
    @endif
@endsection
