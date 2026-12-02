<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $localeDir ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="rw-now" content="{{ now()->getTimestampMs() }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#0E1726">
    <link rel="apple-touch-icon" href="{{ asset('pwa/apple-touch-icon.png') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="HizFlow">
    <title>@yield('title', 'Today') · HizFlow</title>
    <script nonce="{{ $cspNonce ?? '' }}">
        try { var t = localStorage.getItem('rw-theme'); if (t === 'dark' || (!t && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark'); if (localStorage.getItem('rw-nav') === 'closed') document.documentElement.classList.add('nav-closed'); } catch (e) {}
    </script>
    <script nonce="{{ $cspNonce ?? '' }}">window.hzT = @json(\App\Support\JsStrings::forPage(), JSON_UNESCAPED_UNICODE);</script>
    @vite(['resources/css/shell.css', 'resources/js/shell.js'])
</head>
@php
    $nav = [
        ['Today', route('today'), 'today', 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
        ['Dashboard', route('dashboard'), 'dashboard*', 'M4 20V10M10 20V4M16 20v-7M22 20H2'],
        ['Leads', route('leads.list'), 'leads*', 'M16 19v-1a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v1M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM20 19v-1a4 4 0 0 0-3-3.9M16 4.2a3.5 3.5 0 0 1 0 6.6'],
        ['Pipeline', route('deals.focus'), 'deals*', 'M4 5h4v14H4zM10 5h4v9h-4zM16 5h4v5h-4z'],
        ['Inbox', route('inbox.focus'), 'inbox*', 'M21 12.5V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h8M3 8l9 6 9-6'],
        ['Mentions', route('mentions.index'), 'mentions*', 'M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8M16 12a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z'],
        ['Calls', route('calls.focus'), 'calls*', 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z'],
        ['Settings', route('settings.hub'), 'settings*', 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z'],
    ];
    // "Calls" is in the menu only for a workspace that has a phone system connected or has calls on record (or while the person is on a
    // calls page). For everyone else it was an empty screen in a place of honour; Settings still lists it, under "Connect your tools".
    $showCalls = \App\Services\Calls\ZoomConnection::isConnected() || request()->is('calls*')
        || \Illuminate\Support\Facades\Cache::remember('nav-calls:'.(app(\App\Support\CurrentWorkspace::class)->id() ?? 0), app()->environment('testing') ? 0 : 60, fn () => \App\Models\CallRecord::exists());
    // "Mentions" shows only while something is waiting (or on its own page), so most people never see an empty place of honour.
    $nav = array_values(array_filter($nav, fn ($item) => ($item[0] !== 'Calls' || $showCalls) && ($item[0] !== 'Mentions' || ($navMentions ?? 0) > 0 || request()->is('mentions*'))));
    $user = auth()->user();
@endphp
<body class="min-h-dvh bg-canvas text-ink" x-data="shell">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus:z-[60] focus:rounded-lg focus:bg-surface focus:px-4 focus:py-2 focus:text-[14px] focus:font-medium focus:text-ink focus:shadow-pop">{{ __('Skip to the main content') }}</a>
<div class="flex min-h-dvh md:h-dvh md:overflow-hidden">
    {{-- Sidebar: five or six places, nothing else --}}
    <aside class="nav-aside hidden md:flex w-[220px] min-h-0 shrink-0 flex-col px-3 py-4" aria-label="{{ __('Main') }}">
        <div class="flex shrink-0 items-start justify-between pb-5">
        <a href="{{ route('today') }}" class="flex items-center gap-2 px-2">
            <x-brand-mark class="size-7"/>
            <span class="text-[15px] font-semibold tracking-tight">{{ __('HizFlow') }}</span>
        </a>
        <button type="button" @click="toggleNav" class="grid size-8 place-items-center rounded-lg text-ink-3 transition hover:bg-surface-3 hover:text-ink" aria-label="{{ __('Hide the menu') }}" title="{{ __('Hide the menu') }}">
            <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path class="rtl:hidden" d="M15 6l-6 6 6 6"/><path class="hidden rtl:inline" d="M9 6l6 6-6 6"/></svg>
        </button>
        </div>
        {{-- The six places scroll if the window is very short; the footer below never scrolls away or gets cut off. --}}
        @include('partials.search-box', ['id' => 'search-side', 'class' => 'mb-3 px-0.5'])
        <nav class="grid min-h-0 flex-1 content-start gap-0.5 overflow-y-auto">
            @foreach ($nav as [$label, $href, $match, $icon])
                @php($on = request()->routeIs($match) || request()->is($match))
                <a href="{{ $href }}" @if($on) aria-current="page" @endif
                   class="group flex items-center gap-2.5 rounded-lg px-2.5 h-9 text-[13.5px] font-medium transition-colors {{ $on ? 'bg-surface text-ink shadow-[0_0_0_1px_var(--line)]' : 'text-ink-2 hover:bg-surface-3 hover:text-ink' }}">
                    <svg viewBox="0 0 24 24" class="size-[17px] {{ $on ? 'text-accent' : 'text-ink-3 group-hover:text-ink-2' }}" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icon }}"/></svg>
                    {{ $label }}
                    @if ($label === 'Today' && ($navOverdue ?? 0) > 0)
                        <span data-nav-badge title="{{ __('Leads past their reply deadline') }}" class="ms-auto rounded-md bg-late-soft px-1.5 text-[11px] font-semibold text-late">{{ $navOverdue }}</span>
                    @endif
                    @if ($label === 'Mentions' && ($navMentions ?? 0) > 0)
                        <span data-nav-badge title="{{ __('Teammates who asked you to look at a lead') }}" class="ms-auto rounded-md bg-accent-soft px-1.5 text-[11px] font-semibold text-accent">{{ $navMentions }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
        <div class="mt-2 grid shrink-0 gap-1">
            @if (auth()->user()?->is_platform_admin)<a href="{{ route('superadmin.overview') }}" class="flex h-9 items-center gap-2.5 rounded-lg px-3 text-[13.5px] font-medium text-ink-2 hover:bg-surface-3"><svg viewBox="0 0 24 24" class="size-[17px] text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6Z"/></svg>Super admin</a>@endif
            <div class="flex items-center gap-1 px-1">
                <button type="button" @click="toggleDark" data-label-dark="{{ __('Dark mode') }}" data-label-light="{{ __('Light mode') }}" class="flex h-9 flex-1 items-center gap-2.5 rounded-lg px-2 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3 hover:text-ink" aria-label="{{ __('Switch between light and dark mode') }}">
                    <svg viewBox="0 0 24 24" class="size-[17px] text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/></svg>
                    <span x-text="themeLabel">{{ __('Dark mode') }}</span>
                </button>
            </div>
            <x-language-switcher class="app-lang"/>
            <div class="flex items-center gap-2.5 rounded-lg px-2 py-2">
                <span class="grid size-8 place-items-center rounded-full bg-accent-soft text-[12px] font-semibold text-accent">{{ strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                <span class="min-w-0 flex-1 leading-tight">
                    <span class="block truncate text-[13px] font-medium">{{ $user->name }}</span>
                    <span class="block break-all text-[11.5px] text-ink-3" title="{{ $user->email }}">{{ $user->email }}</span>
                </span>
            </div>
            {{-- Written out, like "Dark mode" above it: an icon alone is easy to miss for someone who has never used the product. --}}
            <form method="post" action="{{ route('logout') }}" class="px-1">@csrf
                <button type="submit" class="flex h-9 w-full items-center gap-2.5 rounded-lg px-2 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3 hover:text-ink">
                    <svg viewBox="0 0 24 24" class="size-[17px] text-ink-3 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h3M16 8l4 4-4 4M20 12H9"/></svg>
                    Sign out
                </button>
            </form>
        </div>
    </aside>

    {{-- With the menu hidden, dark mode and sign out stay one click away at the bottom of this thin strip. --}}
    <div class="nav-rail hidden w-11 shrink-0 flex-col items-center justify-between pt-4 pb-4 md:py-4">
        <button type="button" @click="toggleNav" class="grid size-8 place-items-center rounded-lg text-ink-3 transition hover:bg-surface-3 hover:text-ink" aria-label="{{ __('Show the menu') }}" title="{{ __('Show the menu') }}">
            <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path class="rtl:hidden" d="M9 6l6 6-6 6"/><path class="hidden rtl:inline" d="M15 6l-6 6 6 6"/></svg>
        </button>
        <div class="grid gap-1">
            <button type="button" @click="toggleDark" class="grid size-8 place-items-center rounded-lg text-ink-3 transition hover:bg-surface-3 hover:text-ink" aria-label="{{ __('Switch between light and dark mode') }}" title="{{ __('Dark or light mode') }}">
                <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/></svg>
            </button>
            <form method="post" action="{{ route('logout') }}">@csrf
                <button type="submit" class="grid size-8 place-items-center rounded-lg text-ink-3 transition hover:bg-surface-3 hover:text-ink" aria-label="{{ __('Sign out') }}" title="{{ __('Sign out') }}">
                    <svg viewBox="0 0 24 24" class="size-4 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h3M16 8l4 4-4 4M20 12H9"/></svg>
                </button>
            </form>
        </div>
    </div>

    <div class="flex min-w-0 flex-1 flex-col md:min-h-0 md:py-2 md:pe-2">
        {{-- What just happened: saved, failed, or moved. Read out politely; closes itself after a while, or with the button. --}}
        {{-- A form that failed validation is never silent: even when its page shows no message next to the field, this says nothing was saved and why. --}}
        <?php
            $flashText = ['status' => session('status'), 'notice' => session('notice'), 'error' => session('error') ?: ($errors->any() ? ($errors->hasAny(['from', 'to']) ? '' : 'Not saved. ').$errors->first() : ($errors->getBag('move')->any() ? 'Not saved. '.$errors->getBag('move')->first() : null))];
            $flash = collect(['status' => ['bg-ok-soft text-ok', 'status'], 'notice' => ['bg-accent-soft text-accent', 'status'], 'error' => ['bg-late-soft text-late', 'alert']])->filter(fn ($v, $k) => $flashText[$k]);
        ?>
        <main id="main" tabindex="-1" class="sheet-glow focus:outline-none flex min-h-dvh flex-1 flex-col md:min-h-0 md:overflow-hidden md:rounded-2xl md:border md:border-line md:shadow-pop">
            @if (config('routewise.public_demo'))<p class="shrink-0 border-b border-line bg-accent-soft px-5 py-2 text-[13px] text-ink-2 md:px-8" role="note"><strong class="text-ink">{{ __('Public demo.') }}</strong> Synthetic data only. The CRM is a bundled mock, notifications are only recorded, and the data resets daily. You are signed in as an agent, so owner, rule and secret settings are read-only.</p>@endif
            @include('partials.trial-banner', ['tw' => true])
            @include('partials.search-box', ['id' => 'search-top', 'class' => 'shrink-0 px-5 pt-3 md:hidden'])
            {{-- What just happened sits at the top of the page, in the flow, so it can never cover a title or a button. A message that only repeats
                 what the form already says under its fields is dropped by the page itself. --}}
            @if ($flash->isNotEmpty())
                <div class="shrink-0 grid gap-2 px-5 pt-3 md:px-8" x-data="flash" x-show="shown" data-ms="{{ $flash->has('error') || session('invite_link') ? 0 : (session('undo_item') ? 20000 : 6000) }}">
                    @foreach ($flash as $key => [$tone, $role])
                        <div role="{{ $role }}" @if ($key === 'error' && ! session('error') && $errors->any()) data-validation="1" @endif class="flex items-start gap-3 rounded-xl px-4 py-3 text-[13.5px] font-medium {{ $tone }}">
                            <span class="min-w-0 flex-1 break-words">{{ $flashText[$key] }}</span>
                            @if ($key === 'status' && session('undo_item'))
                                {{-- A delete moves the record to the trash for 30 days: this puts it straight back. --}}
                                <form method="post" action="{{ route('trash.restore', session('undo_item')) }}" class="shrink-0">@csrf<button type="submit" class="-my-1 inline-flex h-8 items-center rounded-lg border border-current px-3 text-[13px] font-semibold hover:bg-surface/40">{{ __('Undo') }}</button></form>
                            @endif
                            <button type="button" @click="hide" class="-me-1 grid size-6 shrink-0 place-items-center rounded-md opacity-70 hover:opacity-100" aria-label="{{ __('Close this message') }}"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
                        </div>
                    @endforeach
                </div>
            @endif
            @yield('content')
        </main>
        {{-- Phone: the same six places as a bottom bar with big tap targets --}}
        {{-- A phone keeps the working places only; the dashboard is a link on Today and under Settings. --}}
        @php($bar = array_values(array_filter($nav, fn ($item) => $item[0] !== 'Dashboard')))
        <nav class="sticky bottom-0 z-20 grid {{ [5 => 'grid-cols-5', 6 => 'grid-cols-6', 7 => 'grid-cols-7'][count($bar)] ?? 'grid-cols-5' }} border-t border-line bg-surface/95 backdrop-blur md:hidden pb-[env(safe-area-inset-bottom)]" aria-label="Main">
            @foreach ($bar as [$label, $href, $match, $icon])
                @php($on = request()->routeIs($match) || request()->is($match))
                <a href="{{ $href }}" class="flex h-14 flex-col items-center justify-center gap-0.5 text-[11px] font-medium {{ $on ? 'text-accent' : 'text-ink-3' }}">
                    <span class="relative">
                        <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icon }}"/></svg>
                        @if ($label === 'Today' && ($navOverdue ?? 0) > 0)<span data-nav-badge title="{{ __('Leads past their reply deadline') }}" class="absolute -end-2.5 -top-1.5 rounded-full bg-late px-1 text-[11px] font-semibold leading-4 text-late-ink">{{ $navOverdue }}</span>@endif
                        @if ($label === 'Mentions' && ($navMentions ?? 0) > 0)<span data-nav-badge title="{{ __('Teammates who asked you to look at a lead') }}" class="absolute -end-2.5 -top-1.5 rounded-full bg-accent px-1 text-[11px] font-semibold leading-4 text-accent-ink">{{ $navMentions }}</span>@endif
                    </span>
                    {{ $label }}
                </a>
            @endforeach
        </nav>
    </div>
</div>
@include('partials.zoom-dialer', ['tw' => true])
</body>
</html>
