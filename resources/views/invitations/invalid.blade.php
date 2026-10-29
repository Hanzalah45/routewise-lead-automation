@extends('auth.shell')
@section('title', 'Invitation')

@section('form')
    <h2 class="mb-1">This invitation cannot be used</h2>
    <p class="text-muted-2 mb-4">The link may have expired, been revoked, or already been used. Ask the person who invited you to send a new one.</p>
    <a class="btn btn-primary w-100" href="{{ route('login') }}">Go to sign in</a>
@endsection
