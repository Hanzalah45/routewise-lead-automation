{{-- The one search box: leads, contacts, companies, deals and tags. $id keeps the two copies (side menu, phone top) apart. --}}
<form method="get" action="{{ route('search') }}" role="search" class="{{ $class ?? '' }}">
    <label for="{{ $id }}" class="sr-only">{{ __('Search leads, contacts, companies and deals (at least 2 characters)') }}</label>
    <div class="relative">
        <svg viewBox="0 0 24 24" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-3.5-3.5"/></svg>
        <input id="{{ $id }}" type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}" minlength="2" maxlength="100" autocomplete="off" placeholder="Search everything" class="h-10 w-full rounded-xl border border-line bg-surface-2 ps-9 pe-3 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:border-accent focus:bg-surface">
    </div>
</form>
