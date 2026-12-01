@extends('layouts.guest')
@section('title', __('Verify your email'))

@section('content')
    <h1 class="text-[22px] font-semibold tracking-[-0.02em]">{{ __('Check your email') }}</h1>
    <p class="mt-1 mb-6 text-[14px] text-ink-2">{{ __('We sent a verification link to') }} <b class="font-medium text-ink">{{ auth()->user()->email }}</b>. Open it to continue. The link is valid for {{ (int) config('auth.verification.expire', 60) }} minutes. If it has expired, ask for a new one below.</p>
    <form method="post" action="{{ route('verification.send') }}" x-data="busyForm" @submit="start" data-busy="Sending…">@csrf
        <x-ui.button>{{ __('Send the link again') }}</x-ui.button>
    </form>
    <form method="post" action="{{ route('logout') }}" class="mt-3">@csrf
        <button type="submit" class="text-[13.5px] font-medium text-accent hover:underline">{{ __('Use a different account') }}</button>
    </form>
    <p class="mt-6 text-[12.5px] text-ink-3">{{ __('Nothing arrived? Look in spam, or check that the address is spelled correctly.') }}</p>
@endsection
