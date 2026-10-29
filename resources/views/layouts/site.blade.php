@php
    $title = trim($__env->yieldContent('title'));
    $fullTitle = $title ? $title.' · '.config('app.name') : config('app.name').': answer every lead fast';
    $description = trim($__env->yieldContent('description')) ?: 'Routewise scores each new lead, routes it to the right person, tracks the first response and keeps your CRM in sync, with every decision explained.';
    $canonical = url()->current();
    $signup = config('routewise.signup_enabled') && ! config('routewise.public_demo');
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
    <meta property="og:image" content="{{ asset('brand/routewise-logo.png') }}">
    <meta name="twitter:card" content="summary">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @yield('head')
    @vite(['resources/css/site.scss', 'resources/js/site.js'])
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
    <div class="container bar">
        <a class="brandmark" href="{{ route('site.home') }}" aria-label="{{ config('app.name') }} home">@include('partials.mark', ['size' => 30, 'ink' => '#0E1726'])<span>routewise</span></a>
        <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="site-menu" aria-label="Menu"><i class="bi bi-list fs-4"></i></button>
        <nav class="site-menu" id="site-menu" aria-label="Main">
            @foreach(\App\Site\PageCatalog::nav() as $slug => $page)
                <a class="nav-link-s" href="{{ route("site.{$slug}") }}" @if(request()->routeIs("site.{$slug}")) aria-current="page" @endif>{{ $page['title'] }}</a>
            @endforeach
            <a class="nav-link-s" href="{{ route('site.resources') }}" @if(request()->routeIs('site.resources', 'site.article')) aria-current="page" @endif>Resources</a>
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
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <a class="brandmark mb-3" style="color:#fff" href="{{ route('site.home') }}">@include('partials.mark', ['size' => 28])<span>routewise</span></a>
                <p class="mt-3">Lead-to-CRM automation that answers every lead fast and never loses one.</p>
            </div>
            <div class="col-6 col-lg-2">
                <h2>Product</h2>
                <ul>
                    <li><a href="{{ route('site.features') }}">Features</a></li>
                    <li><a href="{{ route('site.integrations') }}">Integrations</a></li>
                    <li><a href="{{ route('site.pricing') }}">Pricing</a></li>
                    <li><a href="{{ route('site.security') }}">Security</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h2>Company</h2>
                <ul>
                    <li><a href="{{ route('site.about') }}">About</a></li>
                    <li><a href="{{ route('site.resources') }}">Resources</a></li>
                    <li><a href="{{ route('site.contact') }}">Contact</a></li>
                    <li><a href="{{ route('site.solutions') }}">Solutions</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h2>Legal</h2>
                <ul>
                    <li><a href="{{ route('site.terms') }}">Terms (draft)</a></li>
                    <li><a href="{{ route('site.privacy') }}">Privacy (draft)</a></li>
                    <li><a href="{{ route('site.cookies') }}">Cookies</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h2>Account</h2>
                <ul>
                    <li><a href="{{ route('login') }}">Sign in</a></li>
                    @if($signup)<li><a href="{{ route('register') }}">Start free trial</a></li>@endif
                </ul>
            </div>
        </div>
        <div class="legal d-flex flex-wrap justify-content-between gap-2">
            <span>&copy; {{ date('Y') }} {{ config('site.company') }}. All rights reserved.</span>
            <span>Some integrations are built but not yet verified on live accounts; see <a href="{{ route('site.integrations') }}">Integrations</a> for exact status.</span>
        </div>
    </div>
</footer>
</body>
</html>
