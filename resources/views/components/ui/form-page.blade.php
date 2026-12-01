@props(['title', 'sub' => null, 'action', 'method' => 'post', 'back', 'submit' => 'Save'])
{{-- One form in the new shell: heading, a two-column field grid, and Save / Cancel. --}}
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="px-5 pt-8 pb-5 md:px-10">
        <a href="{{ $back }}" class="-my-3 inline-block py-3 text-[13px] text-ink-3 transition hover:text-ink"><svg viewBox="0 0 24 24" class="me-1 inline size-3.5 -translate-y-px rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>Back</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ $title }}</h1>
        @if ($sub)<p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ $sub }}</p>@endif
    </header>
    <form method="post" action="{{ $action }}" novalidate class="border-t border-line px-5 py-7 md:px-10" x-data="busyForm" @submit="start" data-busy="Saving…">
        @csrf
        @if ($method !== 'post') @method($method) @endif
        <div class="grid max-w-3xl gap-5 sm:grid-cols-2">{{ $slot }}</div>
        <p class="mt-6 max-w-3xl text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p>
        <div class="mt-4 flex max-w-3xl items-center gap-3">
            <button type="submit" class="h-11 rounded-xl bg-accent px-6 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ $submit }}</button>
            <a href="{{ $back }}" class="h-11 content-center rounded-xl px-4 text-[14px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
