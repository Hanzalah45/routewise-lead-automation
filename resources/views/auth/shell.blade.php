<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @vite(['resources/css/app.scss', 'resources/js/app.js'])
</head>
<body>
<div class="auth-wrap">
    <section class="auth-brand">
        <div class="logo-plate"><a href="{{ url('/') }}"><img src="{{ asset('brand/routewise-logo.png') }}" alt="Routewise"></a></div>
        <div>
            <div class="eyebrow mb-3" style="color:#6f7b98">Lead-to-CRM automation</div>
            <h1>Answer every lead fast, and never lose one.</h1>
            <p class="lede">Routewise scores each lead, sends it to the right person, tracks the first response and keeps your CRM in sync, with every decision explained.</p>
        </div>
        <div class="fs-xs" style="color:#6f7b98">Your data stays inside your workspace. No card needed to start a free trial.</div>
    </section>

    <section class="auth-form">
        <div class="box">
            <div class="d-lg-none mb-4 d-flex align-items-center gap-2">@include('partials.mark', ['size' => 30, 'ink' => '#0E1726'])<span class="fw-semibold fs-5">routewise</span></div>
            @yield('form')
        </div>
    </section>
</div>
<div class="toast-stack" id="toastStack"></div>
<script nonce="{{ $cspNonce ?? '' }}">window.__flash = @json(['status' => session('status'), 'error' => $errors->any() ? $errors->first() : session('error')]);</script>
</body>
</html>
