<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $localeDir ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <script nonce="{{ $cspNonce ?? '' }}">
        try { var t = localStorage.getItem('rw-theme'); if (t === 'dark' || (!t && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark'); } catch (e) {}
    </script>
    @vite(['resources/css/shell.css'])
</head>
<body class="min-h-dvh bg-canvas text-ink">
{{-- Error pages must work when the database or the session is not available, so nothing here asks for the user or the workspace. --}}
<main class="grid min-h-dvh place-items-center px-5 py-10 text-center">
    <div class="max-w-md">
        <a href="{{ url('/') }}" class="inline-flex items-center gap-2.5">
            <span class="grid size-9 place-items-center rounded-xl bg-ink text-canvas"><svg viewBox="0 0 24 24" class="size-[18px]" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 17c4 0 4-10 8-10s4 10 8 10"/></svg></span>
            <span class="text-[19px] font-semibold tracking-tight">{{ __('HizFlow') }}</span>
        </a>
        <p class="clock mt-10 text-[56px] font-semibold leading-none tracking-tight text-ink-3" aria-label="Error code @yield('code')">@yield('code')</p>
        <h1 class="mt-4 text-[26px] font-semibold leading-8 tracking-[-0.02em]">@yield('title')</h1>
        <p class="mt-2 text-[15px] leading-relaxed text-ink-2">@yield('message')</p>
        <div class="mt-7 flex flex-wrap justify-center gap-2">
            <a href="{{ url('/today') }}" class="inline-flex h-11 items-center rounded-xl bg-accent px-6 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90">{{ __('Go to Today') }}</a>
            <a href="{{ url('/') }}" class="inline-flex h-11 items-center rounded-xl border border-line-strong px-6 text-[14.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Home page') }}</a>
        </div>
    </div>
</main>
</body>
</html>
