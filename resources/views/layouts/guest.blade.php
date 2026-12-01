<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $localeDir ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="theme-color" content="#0E1726">
    <link rel="apple-touch-icon" href="{{ asset('pwa/apple-touch-icon.png') }}">
    <script nonce="{{ $cspNonce ?? '' }}">
        try { var t = localStorage.getItem('rw-theme'); if (t === 'dark' || (!t && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark'); } catch (e) {}
    </script>
    @vite(['resources/css/shell.css', 'resources/js/shell.js'])
</head>
<body class="min-h-dvh bg-canvas text-ink">
<main class="mx-auto grid min-h-dvh w-full max-w-[1100px] items-center px-5 py-10 md:grid-cols-[1fr_400px] md:gap-16 md:px-10">
    <section class="hidden md:block" aria-hidden="true">
        <a href="{{ url('/') }}" class="flex items-center gap-2.5">
            <span class="grid size-9 place-items-center rounded-xl bg-ink text-canvas"><svg viewBox="0 0 24 24" class="size-[18px]" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 17c4 0 4-10 8-10s4 10 8 10"/></svg></span>
            <span class="text-[19px] font-semibold tracking-tight">{{ __('HizFlow') }}</span>
        </a>
        <p class="mt-12 max-w-md text-[40px] font-semibold leading-[46px] tracking-[-0.03em]">{{ __('Answer every lead fast, and never lose one.') }}</p>
        <p class="mt-5 max-w-md text-[16px] leading-relaxed text-ink-2">{{ __('HizFlow shows who is waiting, how long they have waited, and who owns them, with every decision explained.') }}</p>
    </section>

    <section class="mx-auto w-full max-w-[400px]">
        <a href="{{ url('/') }}" class="mb-8 flex items-center gap-2.5 md:hidden">
            <span class="grid size-8 place-items-center rounded-lg bg-ink text-canvas"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 17c4 0 4-10 8-10s4 10 8 10"/></svg></span>
            <span class="text-[17px] font-semibold tracking-tight">{{ __('HizFlow') }}</span>
        </a>
        <div class="rounded-2xl border border-line bg-surface p-7 shadow-pop">
            @if (session('status'))<p class="mb-5 rounded-xl bg-ok-soft px-4 py-3 text-[13.5px] text-ok" role="status">{{ session('status') }}</p>@endif
            @if (session('error'))<p class="mb-5 rounded-xl bg-late-soft px-4 py-3 text-[13.5px] text-late" role="alert">{{ session('error') }}</p>@endif
            @yield('content')
        </div>
        <p class="mt-5 text-center text-[12.5px] text-ink-3">{{ __('Your data stays inside your workspace.') }}</p>
    </section>
</main>
</body>
</html>
