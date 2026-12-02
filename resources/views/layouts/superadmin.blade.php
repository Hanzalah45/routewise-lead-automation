<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · Super admin · {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <script nonce="{{ $cspNonce ?? '' }}">try { var t = localStorage.getItem('rw-theme'); if (t === 'dark' || (!t && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark'); } catch (e) {}</script>
    @vite(['resources/css/shell.css', 'resources/js/shell.js'])
</head>
<body class="min-h-dvh bg-canvas text-ink">
<header class="border-b border-line bg-surface">
    <div class="mx-auto flex w-full max-w-[1200px] flex-wrap items-center gap-x-6 gap-y-2 px-5 py-3">
        <a href="{{ route('superadmin.overview') }}" class="flex items-center gap-2 font-semibold tracking-tight">
            <x-brand-mark class="size-8"/>
            Super admin
        </a>
        <nav class="flex flex-wrap gap-1 text-[14px]" aria-label="Super admin">
            @foreach (['superadmin.overview' => 'Overview', 'superadmin.workspaces' => 'Companies', 'superadmin.admins' => 'Admins', 'superadmin.tokens' => 'API tokens'] as $route => $label)
                <a href="{{ route($route) }}" @class(['rounded-lg px-3 py-1.5', 'bg-surface-2 font-medium' => request()->routeIs($route) || ($route === 'superadmin.workspaces' && request()->routeIs('superadmin.workspace')), 'text-ink-2 hover:bg-surface-2' => ! request()->routeIs($route)]) @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
            <a href="{{ route('api-docs') }}" class="rounded-lg px-3 py-1.5 text-ink-2 hover:bg-surface-2">API reference</a>
        </nav>
        <div class="ms-auto flex items-center gap-3 text-[13px] text-ink-2">
            @if (auth()->user()->memberships()->where('status', 'active')->exists())<a href="{{ url('/today') }}" class="underline">Back to the app</a>@endif
            <form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="underline">Sign out</button></form>
        </div>
    </div>
</header>
<main class="mx-auto w-full max-w-[1200px] px-5 py-8">
    @if (session('status'))<p class="mb-5 rounded-xl bg-ok-soft px-4 py-3 text-[13.5px] text-ok" role="status">{{ session('status') }}</p>@endif
    @if (session('error'))<p class="mb-5 rounded-xl bg-late-soft px-4 py-3 text-[13.5px] text-late" role="alert">{{ session('error') }}</p>@endif
    @if ($errors->any())<p class="mb-5 rounded-xl bg-late-soft px-4 py-3 text-[13.5px] text-late" role="alert">{{ $errors->first() }}</p>@endif
    @yield('content')
    <p class="mt-10 text-[12.5px] text-ink-3">This area shows accounts, people and plans, and how much each company uses. It never shows a company's leads, contacts, messages or notes.</p>
</main>
</body>
</html>
