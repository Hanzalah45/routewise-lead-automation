@extends('auth.shell')
@section('title', 'Invitation')

@section('form')
    <h2 class="mb-1">Join {{ $invitation->workspace->name }}</h2>
    <p class="text-muted-2 mb-4">{{ $invitation->inviter?->name ?? 'Someone' }} invited <b>{{ $invitation->email }}</b> as <b>{{ $invitation->role }}</b>.</p>
    @if(! $matches)
        <div class="alert alert-warning fs-sm">You are signed in as <b>{{ auth()->user()->email }}</b>, but this invitation was sent to a different address. Sign out and use the invited address.</div>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-outline-secondary w-100" type="submit">Sign out</button></form>
    @elseif(! $verified)
        <div class="alert alert-warning fs-sm">Verify your email address first, then open this link again.</div>
        <a class="btn btn-primary w-100" href="{{ route('verification.notice') }}">Verify email</a>
    @else
        <form method="post" action="{{ route('invitations.accept', $token) }}">@csrf<button class="btn btn-primary w-100" type="submit">Accept and join</button></form>
    @endif
@endsection
