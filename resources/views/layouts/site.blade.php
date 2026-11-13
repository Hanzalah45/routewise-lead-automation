@php
    $title = trim(html_entity_decode($__env->yieldContent('title'), ENT_QUOTES));
    $fullTitle = $title ? $title.' · '.config('app.name') : config('app.name').': every lead answered by the right person, on the clock';
    $description = trim(html_entity_decode($__env->yieldContent('description'), ENT_QUOTES)) ?: 'Routewise scores each new lead, routes it to the right person, runs a first-response clock and keeps your CRM in sync, with the reason for every decision on the record.';
    $canonical = \App\Site\Seo::canonical(request());
    $crumbs = \App\Site\Seo::breadcrumbs(request());
    $indexable = \App\Site\Seo::indexable();
    $ogType = request()->routeIs('site.article') ? 'article' : 'website';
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
    @unless($indexable)<meta name="robots" content="noindex, nofollow">@endunless
    <meta property="og:type" content="{{ $ogType }}">
    <meta property="og:locale" content="en_US">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Routewise: every lead answered by the right person, on the clock">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $fullTitle }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @yield('head')
    @if($crumbs)<script type="application/ld+json">{!! \App\Site\StructuredData::breadcrumbs($crumbs) !!}</script>@endif
    @vite(['resources/css/site.scss', 'resources/js/site.js'])
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
    <div class="wrap bar">
        <a class="brandmark" href="{{ route('site.home') }}" aria-label="{{ config('app.name') }} home"><img src="{{ asset('brand/routewise-logo-clear.png') }}" width="1102" height="192" alt="Routewise"></a>
        <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="site-nav" aria-label="Menu"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
        <nav class="site-nav" id="site-nav" aria-label="Main">
            <ul class="site-menu">
                <li>
                    <button class="m-link" type="button" data-dropdown aria-expanded="false" aria-controls="sub-product" @if(request()->routeIs('site.platform', 'site.integrations', 'site.security')) aria-current="page" @endif>Product <svg class="chev" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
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
    @if(count($crumbs) > 1)
        <nav class="crumbs wrap" aria-label="Breadcrumb">
            <ol>@foreach($crumbs as $crumb)<li>@if($loop->last)<span aria-current="page">{{ $crumb['name'] }}</span>@else<a href="{{ $crumb['url'] }}">{{ $crumb['name'] }}</a>@endif</li>@endforeach</ol>
        </nav>
    @endif
    @yield('content')
</main>

<footer class="site-footer">
    <div class="wrap">
        <div class="row g-5">
            <div class="col-12 col-lg-4">
                <a class="footer-logo" href="{{ route('site.home') }}" aria-label="{{ config('app.name') }} home"><img src="{{ asset('brand/routewise-logo-clear-reversed.png') }}" width="1102" height="192" alt="Routewise" loading="lazy"></a>
                <p class="footer-desc">Lead response software with a built-in CRM.</p>
                @if($signup)<a class="btn btn-saffron" href="{{ route('register') }}">Start free trial</a>@else<a class="btn btn-saffron" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a demo</a>@endif
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <h2>Product</h2>
                <ul>
                    <li><a href="{{ route('site.platform') }}">Platform</a></li>
                    <li><a href="{{ route('site.solutions') }}">Solutions</a></li>
                    <li><a href="{{ route('site.integrations') }}">Integrations</a></li>
                    <li><a href="{{ route('site.pricing') }}">Pricing</a></li>
                </ul>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <h2>Resources</h2>
                <ul>
                    <li><a href="{{ route('site.resources') }}">Guides</a></li>
                    <li><a href="{{ route('site.availability') }}">Availability</a></li>
                    <li><a href="{{ route('site.security') }}">Security</a></li>
                </ul>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <h2>Company</h2>
                <ul>
                    <li><a href="{{ route('site.about') }}">About</a></li>
                    <li><a href="{{ route('site.contact') }}">Contact</a></li>
                    <li><a href="{{ route('login') }}">Sign in</a></li>
                </ul>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <h2>Legal</h2>
                <ul>
                    @php $draftTag = \App\Site\LegalFacts::final() ? '' : ' (draft)'; @endphp
                    <li><a href="{{ route('site.terms') }}">Terms{{ $draftTag }}</a></li>
                    <li><a href="{{ route('site.privacy') }}">Privacy{{ $draftTag }}</a></li>
                    <li><a href="{{ route('site.dpa') }}">Data processing{{ $draftTag }}</a></li>
                    <li><a href="{{ route('site.cookies') }}">Cookie preferences</a></li>
                </ul>
            </div>
        </div>
        <div class="legal">
            <span>&copy; {{ date('Y') }} {{ config('site.company') }}</span>
        </div>
    </div>
</footer>
</body>
</html>
