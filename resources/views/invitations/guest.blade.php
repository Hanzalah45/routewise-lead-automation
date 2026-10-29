@extends('auth.shell')
@section('title', 'Invitation')

@section('form')
    <h2 class="mb-1">Join {{ $invitation->workspace->name }}</h2>
    <p class="text-muted-2 mb-4">{{ $invitation->inviter?->name ?? 'Someone' }} invited <b>{{ $invitation->email }}</b> as <b>{{ $invitation->role }}</b>. Sign in, or create an account with that email address, to accept.</p>
    <a class="btn btn-primary w-100 mb-2" href="{{ route('login') }}">Sign in</a>
    @if($canRegister)<a class="btn btn-outline-secondary w-100" href="{{ route('register') }}">Create an account</a>@endif
@endsection
