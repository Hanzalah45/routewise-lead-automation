@extends('layouts.shell')
@section('title', __('Edit role'))

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('roles.index') }}" class="-my-3 inline-block py-3 text-[13px] text-ink-3 hover:text-ink">{{ __('‹ Custom roles') }}</a>
        <h1 class="mt-1 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ $role->name }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ $people }} {{ $people === 1 ? 'person has' : 'people have' }} this role. Changes apply to them straight away.</p>
    </header>
    <form method="post" action="{{ route('roles.update', $role) }}" novalidate class="max-w-xl border-t border-line px-5 py-6 md:px-8">@csrf @method('PUT')
        @include('roles._fields', ['role' => $role])
        <div class="mt-6 flex items-center gap-3">
            <button type="submit" class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Save role') }}</button>
            <a href="{{ route('roles.index') }}" class="text-[13.5px] text-ink-3 hover:text-ink">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
@endsection
