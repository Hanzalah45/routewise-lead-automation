@extends('auth.shell')
@section('title', 'Verify your email')

@section('form')
    <h2 class="mb-1">Check your email</h2>
    <p class="text-muted-2 mb-4">We sent a verification link to <b>{{ auth()->user()->email }}</b>. Open it to continue. The link works once.</p>
    <form method="post" action="{{ route('verification.send') }}" class="mb-3">@csrf
        <button class="btn btn-primary w-100" type="submit">Send the link again</button>
    </form>
    <form method="post" action="{{ route('logout') }}">@csrf
        <button class="btn btn-link p-0" type="submit">Use a different account</button>
    </form>
    <p class="fs-xs text-muted-2 mt-4 mb-0">Nothing arrived? Look in spam, or check that the address is spelled correctly.</p>
@endsection
