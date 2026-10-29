@php
    $title = trim($__env->yieldContent('title'));
    $fullTitle = $title ? $title.' · '.config('app.name') : config('app.name').': every lead answered by the right person, on the clock';
    $description = trim($__env->yieldContent('description')) ?: 'Routewise scores each new lead, routes it to the right person, runs a first-response clock and keeps your CRM in sync, with the reason for every decision on the record.';
    $canonical = url()->current();
    $signup = config('routewise.signup_enabled') && ! config('routewise.public_demo');
    $ogImage = asset('images/og-routewise.png');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $fullTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @yield('head')
    @vite(['resources/css/site.scss', 'resources/js/site.js'])
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
    <div class="wrap bar">
        <a class="brandmark" href="{{ route('site.home') }}" aria-label="{{ config('app.name') }} home">@include('partials.mark', ['size' => 30, 'ink' => '#0B1220'])<span>routewise</span></a>
        <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="site-nav" aria-label="Menu"><i class="bi bi-list fs-4"></i></button>
        <nav class="site-nav" id="site-nav" aria-label="Main">
            <ul class="site-menu">
                <li>
                    <button class="m-link" type="button" data-dropdown aria-expanded="false" aria-controls="sub-product" @if(request()->routeIs('site.platform', 'site.integrations', 'site.security')) aria-current="page" @endif>Product <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                    <ul class="m-sub" id="sub-product">
                        <li><a href="{{ route('site.platform') }}"><strong>Platform</strong><span>What exists today and what does not</span></a></li>
                        <li><a href="{{ route('site.integrations') }}"><strong>Integrations</strong><span>Every connection, with its real status</span></a></li>
                        <li><a href="{{ route('site.security') }}"><strong>Security</strong><span>What we do, and what we have not done</span></a></li>
                    </ul>
                </li>
                <li><a class="m-link" href="{{ route('site.solutions') }}" @if(request()->routeIs('site.solutions')) aria-current="page" @endif>Solutions</a></li>
                <li><a class="m-link" href="{{ route('site.pricing') }}" @if(request()->routeIs('site.pricing')) aria-current="page" @endif>Pricing</a></li>
                <li><a class="m-link" href="{{ route('site.resources') }}" @if(request()->routeIs('site.resources', 'site.article')) aria-current="page" @endif>Resources</a></li>
            </ul>
            <div class="site-actions">
                @auth
                    <a class="btn btn-ink" href="{{ route('dashboard') }}">Open app</a>
                @else
                    <a class="btn btn-line" href="{{ route('login') }}">Sign in</a>
                    @if($signup)
                        <a class="btn btn-saffron" href="{{ route('register') }}">Start free trial</a>
                    @else
                        <a class="btn btn-saffron" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a demo</a>
                    @endif
                @endauth
            </div>
        </nav>
    </div>
</header>

<main id="main">
    @yield('content')
</main>

<footer class="site-footer">
    <div class="wrap">
        <div class="row g-5">
            <div class="col-lg-5">
                <p class="big">Lead response, with the working shown.</p>
                <p class="mt-3">Routewise is early software with an honest status for everything it does. Ask us anything.</p>
            </div>
            <div class="col-6 col-lg-2 offset-lg-1">
                <h2>Product</h2>
                <ul>
                    <li><a href="{{ route('site.platform') }}">Platform</a></li>
                    <li><a href="{{ route('site.integrations') }}">Integrations</a></li>
                    <li><a href="{{ route('site.pricing') }}">Pricing</a></li>
                    <li><a href="{{ route('site.security') }}">Security</a></li>
                    <li><a href="{{ route('site.solutions') }}">Solutions</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h2>Company</h2>
                <ul>
                    <li><a href="{{ route('site.about') }}">About</a></li>
                    <li><a href="{{ route('site.resources') }}">Resources</a></li>
                    <li><a href="{{ route('site.contact') }}">Contact</a></li>
                    <li><a href="{{ route('login') }}">Sign in</a></li>
                    @if($signup)<li><a href="{{ route('register') }}">Start free trial</a></li>@endif
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h2>Legal</h2>
                <ul>
                    <li><a href="{{ route('site.terms') }}">Terms (draft)</a></li>
                    <li><a href="{{ route('site.privacy') }}">Privacy (draft)</a></li>
                    <li><a href="{{ route('site.cookies') }}">Cookie preferences</a></li>
                </ul>
            </div>
        </div>
        <div class="legal">
            <span>&copy; {{ date('Y') }} {{ config('site.company') }}</span>
            <span>Some integrations are built but not yet verified on live accounts. <a href="{{ route('site.integrations') }}">See exact status</a>.</span>
        </div>
    </div>
</footer>
</body>
</html>
