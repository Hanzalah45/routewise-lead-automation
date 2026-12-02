@extends('layouts.guest')
@section('title', __('Workspace suspended'))

@section('content')
<h1 class="text-[22px] font-semibold tracking-tight">{{ __('This workspace is suspended') }}</h1>
<p class="mt-3 text-[14.5px] leading-relaxed text-ink-2">{{ __('Nobody can open it for now. Your data is kept. Contact us to find out why and to switch it back on.') }}</p>
<form method="post" action="{{ route('logout') }}" class="mt-6">@csrf<button type="submit" class="rounded-xl border border-line px-4 py-2 text-[14px] font-medium">{{ __('Sign out') }}</button></form>
@endsection
