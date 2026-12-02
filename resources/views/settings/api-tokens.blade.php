@extends('layouts.shell')
@section('title', __('API tokens'))

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('API tokens') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Let your own tools read or change your workspace through the HizFlow API. A token acts as you and can never do more than your role.') }}
            <a href="{{ route('api-docs') }}" class="text-accent underline" target="_blank" rel="noopener">{{ __('Open the API reference') }}</a></p>
    </header>

    <div class="max-w-3xl border-t border-line px-5 py-6 md:px-8">
        @if (session('new_token'))
            <div class="mb-5 rounded-xl border border-line bg-surface-2 p-4" role="status">
                <p class="text-[13px] text-ink-2">{{ __('Your new token (shown only now):') }}</p>
                <code class="mt-1 block break-all text-[15px] font-semibold">{{ session('new_token') }}</code>
            </div>
        @endif

        <form method="post" action="{{ route('api-tokens.store') }}" class="grid gap-3 sm:grid-cols-[1fr_auto_auto_auto] sm:items-end">
            @csrf
            <x-ui.f-input name="name" id="token-name" label="{{ __('Name') }}" required maxlength="80" hint="{{ __('What will use it, for example Zapier or our website.') }}"/>
            <x-ui.f-select name="access" label="{{ __('Access') }}"><option value="read">{{ __('Read only') }}</option><option value="write">{{ __('Read and change') }}</option></x-ui.f-select>
            <x-ui.f-select name="days" label="{{ __('Lasts') }}"><option value="90">{{ __('90 days') }}</option><option value="30">{{ __('30 days') }}</option><option value="365">{{ __('1 year') }}</option><option value="0">{{ __('Until revoked') }}</option></x-ui.f-select>
            <button type="submit" class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink">{{ __('Make token') }}</button>
        </form>

        <h2 class="mt-8 text-[15px] font-semibold">{{ __('Your tokens') }}</h2>
        <div class="mt-2 divide-y divide-line">
            @forelse ($tokens as $t)
                <div class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p class="font-medium">{{ $t->name }} <code class="text-[12.5px] text-ink-3">{{ $t->prefix }}…</code></p>
                        <p class="text-[12.5px] text-ink-3">{{ $t->can_write ? __('Read and change') : __('Read only') }} · {{ __('made by :name', ['name' => $t->user?->name ?? '?']) }} · {{ $t->expires_at ? __('ends :date', ['date' => $t->expires_at->translatedFormat('j M Y')]) : __('no end date') }} · {{ $t->last_used_at ? __('used :when', ['when' => $t->last_used_at->diffForHumans()]) : __('never used') }}</p>
                    </div>
                    <x-ui.confirm-delete :action="route('api-tokens.destroy', $t->id)" :message="__('Revoke this token? Anything using it stops at once.')" label="{{ __('Revoke') }}" confirm="{{ __('Yes, revoke') }}"/>
                </div>
            @empty
                <p class="py-3 text-[13.5px] text-ink-3">{{ __('No tokens yet.') }}</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
