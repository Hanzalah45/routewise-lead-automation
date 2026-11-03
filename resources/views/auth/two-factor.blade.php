@extends('auth.shell')
@section('title', 'Two-factor code')

@section('form')
    <h2 class="mb-1">Enter your code</h2>
    <p class="text-muted-2 mb-4">Open your authenticator app and type the 6 digits it shows for Routewise. Lost your phone? Use one of your recovery codes instead.</p>
    <form method="post" action="{{ route('two-factor.verify') }}" novalidate>
        @csrf
        <div class="mb-4">
            <label for="code" class="form-label">Code</label>
            <input type="text" id="code" name="code" inputmode="text" autocomplete="one-time-code" class="form-control @error('code') is-invalid @enderror" maxlength="40" required autofocus>
            @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button class="btn btn-primary w-100" type="submit">Continue</button>
    </form>
    <p class="fs-sm text-muted-2 mt-4 mb-0"><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
