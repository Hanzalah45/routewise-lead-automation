@extends('auth.shell')
@section('title', __('Invitation'))

@section('form')
    <h1 class="text-[22px] font-semibold tracking-[-0.02em]">Join {{ $invitation->workspace->name }}</h1>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">{{ $invitation->inviter?->name ?? 'Someone' }} invited <b class="text-ink">{{ $invitation->email }}</b> {{ __('as') }} <b class="text-ink">{{ \App\Support\Roles::label($invitation->role) }}</b>{{ __('. Sign in, or create an account with that email address, to accept.') }}</p>
    <div class="grid gap-2">
        <a class="inline-flex h-11 items-center justify-center rounded-xl bg-accent text-[14.5px] font-medium text-accent-ink transition hover:opacity-90" href="{{ route('login', ['email' => $invitation->email]) }}">Sign in</a>
        @if ($canRegister)<a class="inline-flex h-11 items-center justify-center rounded-xl border border-line-strong text-[14.5px] font-medium text-ink-2 transition hover:bg-surface-3" href="{{ route('register', ['email' => $invitation->email]) }}">Create an account</a>@endif
    </div>
@endsection
