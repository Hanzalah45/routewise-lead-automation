@extends('auth.shell')
@section('title', 'Reset your password')

@section('form')
    <h2 class="mb-1">Forgot your password?</h2>
    <p class="text-muted-2 mb-4">Enter your email and we will send a link to choose a new one.</p>
    <form method="post" action="{{ route('password.email') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="email" class="form-label">Email</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" autocomplete="email" required autofocus>
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button class="btn btn-primary w-100" type="submit">Send reset link</button>
    </form>
    <p class="fs-sm text-muted-2 mt-4 mb-0"><a href="{{ route('login') }}">Back to sign in</a></p>
@endsection
