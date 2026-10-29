@extends('auth.shell')
@section('title', 'Create your account')

@section('form')
    <h2 class="mb-1">Create your account</h2>
    <p class="text-muted-2 mb-4">Start a {{ config('routewise.trial_days') }}-day free trial. No card is asked for.</p>
    <form method="post" action="{{ route('register.store') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label for="name" class="form-label">Your name</label>
            <input type="text" id="name" name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror" autocomplete="name" required autofocus maxlength="120">
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label for="email" class="form-label">Work email</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" autocomplete="email" required>
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <input type="password" id="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" required minlength="10">
            <div class="form-text">At least 10 characters, with letters and numbers.</div>
            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label for="password_confirmation" class="form-label">Repeat the password</label>
            <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" autocomplete="new-password" required>
        </div>
        <div class="form-check mb-4">
            <input class="form-check-input @error('terms') is-invalid @enderror" type="checkbox" name="terms" id="terms" value="1" required>
            <label class="form-check-label" for="terms">I agree to the <a href="{{ url('/terms') }}" target="_blank" rel="noopener">terms</a> and the <a href="{{ url('/privacy') }}" target="_blank" rel="noopener">privacy policy</a>.</label>
            @error('terms')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <button class="btn btn-primary w-100" type="submit">Create account</button>
    </form>
    <p class="fs-sm text-muted-2 mt-4 mb-0">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
@endsection
