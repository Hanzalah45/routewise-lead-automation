@php
    $title = trim(html_entity_decode($__env->yieldContent('title'), ENT_QUOTES));
    $fullTitle = $title ? $title.' · '.config('app.name') : config('app.name').': every enquiry answered by the right person, on the clock';
    $description = trim(html_entity_decode($__env->yieldContent('description'), ENT_QUOTES)) ?: 'HizFlow scores each new enquiry, routes it to the right person, runs a first-response clock and keeps your CRM in sync, with the reason for every decision on the record.';
    $canonical = \App\Site\Seo::canonical(request());
    $crumbs = \App\Site\Seo::breadcrumbs(request());
    $indexable = \App\Site\Seo::indexable();
    $ogType = request()->routeIs('site.article') ? 'article' : 'website';
    $signup = config('hizflow.signup_enabled') && ! config('hizflow.public_demo');
    $ogImage = asset('images/og-hizflow.png');
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $localeDir ?? 'ltr' }}">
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
    <meta property="og:image:alt" content="HizFlow: every enquiry answered by the right person, on the clock">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $fullTitle }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @yield('head')
    @if($crumbs)<script type="application/ld+json">{!! \App\Site\StructuredData::breadcrumbs($crumbs) !!}</script>@endif
    <meta name="color-scheme" content="light dark">
    {{-- The person's own choice (the button in the header) is applied before the page paints, so there is no flash of the other theme. --}}
    <script nonce="{{ $cspNonce ?? '' }}">try { var t = localStorage.getItem('hz-theme'); if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t); } catch (e) {}</script>
    @vite(['resources/css/site.scss', 'resources/js/site.js'])
</head>
<body>
<a class="skip-link" href="#main">{{ __('Skip to content') }}</a>

<header class="site-header">
    <div class="wrap bar">
        <a class="brandmark" href="{{ route('site.home') }}" aria-label="{{ config('app.name') }} home"><img class="logo-light" src="{{ asset('brand/hizflow-logo-clear.svg') }}" width="860" height="192" alt="{{ __('HizFlow') }}"><img class="logo-dark" src="{{ asset('brand/hizflow-logo-clear-reversed.svg') }}" width="860" height="192" alt="{{ __('HizFlow') }}"></a>
        <button class="nav-toggle" type="button" data-nav-toggle aria-expanded="false" aria-controls="site-nav" aria-label="{{ __('Menu') }}"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
        <nav class="site-nav" id="site-nav" aria-label="{{ __('Main') }}">
            <ul class="site-menu">
                <li>
                    <button class="m-link" type="button" data-dropdown aria-expanded="false" aria-controls="sub-product" @if(request()->routeIs('site.platform', 'site.integrations', 'site.security')) aria-current="page" @endif>Product <svg class="chev" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
                    <ul class="m-sub" id="sub-product">
                        <li><a href="{{ route('site.platform') }}"><strong>{{ __('Platform') }}</strong><span>{{ __('Every tool, from capture to reports') }}</span></a></li>
                        <li><a href="{{ route('site.integrations') }}"><strong>{{ __('Integrations') }}</strong><span>{{ __('How enquiries and messages reach you') }}</span></a></li>
                        <li><a href="{{ route('site.security') }}"><strong>{{ __('Security') }}</strong><span>{{ __('Roles, audit log and privacy') }}</span></a></li>
                        <li><a href="{{ route('docs') }}"><strong>{{ __('API documentation') }}</strong><span>{{ __('Connect your own systems and try it live') }}</span></a></li>
                    </ul>
                </li>
                <li><a class="m-link" href="{{ route('site.solutions') }}" @if(request()->routeIs('site.solutions')) aria-current="page" @endif>Solutions</a></li>
                <li><a class="m-link" href="{{ route('site.pricing') }}" @if(request()->routeIs('site.pricing')) aria-current="page" @endif>Pricing</a></li>
                <li><a class="m-link" href="{{ route('site.resources') }}" @if(request()->routeIs('site.resources', 'site.article')) aria-current="page" @endif>Resources</a></li>
            </ul>
            <div class="site-actions">
                <x-language-switcher/>
                <button class="theme-toggle" type="button" data-theme-toggle aria-label="{{ __('Switch to the dark theme') }}" title="{{ __('Switch theme') }}">
                    <svg class="i-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
                    <svg class="i-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                </button>
                @auth
                    <a class="btn btn-ink" href="{{ route('dashboard') }}">{{ __('Open app') }}</a>
                @else
                    <a class="btn btn-line" href="{{ route('login') }}">{{ __('Sign in') }}</a>
                    @if($signup)
                        <a class="btn btn-saffron" href="{{ route('register') }}">{{ __('Start free trial') }}</a>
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
        <nav class="crumbs wrap" aria-label="{{ __('Breadcrumb') }}">
            <ol>@foreach($crumbs as $crumb)<li>@if($loop->last)<span aria-current="page">{{ $crumb['name'] }}</span>@else<a href="{{ $crumb['url'] }}">{{ $crumb['name'] }}</a>@endif</li>@endforeach</ol>
        </nav>
    @endif
    @yield('content')
</main>

<footer class="site-footer">
    <div class="wrap">
        <div class="row g-5">
            <div class="col-12 col-lg-4">
                <a class="footer-logo" href="{{ route('site.home') }}" aria-label="{{ config('app.name') }} home"><img src="{{ asset('brand/hizflow-logo-clear-reversed.svg') }}" width="860" height="192" alt="{{ __('HizFlow') }}" loading="lazy"></a>
                <p class="footer-desc">{{ __('Lead response software with a built-in CRM.') }}</p>
                @if($signup)<a class="btn btn-saffron" href="{{ route('register') }}">{{ __('Start free trial') }}</a>@else<a class="btn btn-saffron" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a demo</a>@endif
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <h2>{{ __('Product') }}</h2>
                <ul>
                    <li><a href="{{ route('site.platform') }}">{{ __('Platform') }}</a></li>
                    <li><a href="{{ route('site.solutions') }}">{{ __('Solutions') }}</a></li>
                    <li><a href="{{ route('site.integrations') }}">{{ __('Integrations') }}</a></li>
                    <li><a href="{{ route('site.pricing') }}">{{ __('Pricing') }}</a></li>
                </ul>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <h2>{{ __('Resources') }}</h2>
                <ul>
                    <li><a href="{{ route('site.resources') }}">{{ __('Guides') }}</a></li>
                    <li><a href="{{ route('docs') }}">{{ __('API documentation') }}</a></li>
                    <li><a href="{{ route('site.availability') }}">{{ __('Availability') }}</a></li>
                    <li><a href="{{ route('site.security') }}">{{ __('Security') }}</a></li>
                </ul>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <h2>{{ __('Company') }}</h2>
                <ul>
                    <li><a href="{{ route('site.about') }}">{{ __('About') }}</a></li>
                    <li><a href="{{ route('site.contact') }}">{{ __('Contact') }}</a></li>
                    <li><a href="{{ route('login') }}">{{ __('Sign in') }}</a></li>
                </ul>
            </div>
            <div class="col-6 col-md-3 col-lg-2">
                <h2>{{ __('Legal') }}</h2>
                <ul>
                    @php $draftTag = \App\Site\LegalFacts::final() ? '' : ' (draft)'; @endphp
                    <li><a href="{{ route('site.terms') }}">{{ __('Terms') }}{{ $draftTag ? ' ('.__('draft').')' : '' }}</a></li>
                    <li><a href="{{ route('site.privacy') }}">{{ __('Privacy') }}{{ $draftTag ? ' ('.__('draft').')' : '' }}</a></li>
                    <li><a href="{{ route('site.dpa') }}">{{ __('Data processing') }}{{ $draftTag ? ' ('.__('draft').')' : '' }}</a></li>
                    <li><a href="{{ route('site.subprocessors') }}">{{ __('Sub-processors') }}</a></li>
                    <li><a href="{{ route('site.cookies') }}">{{ __('Cookie preferences') }}</a></li>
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
