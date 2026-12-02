{{-- The API documentation. English only, like the API itself. --}}
<!doctype html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }} API docs</title>
    <meta name="description" content="@yield('description')">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <script nonce="{{ $cspNonce ?? '' }}">try { var t = localStorage.getItem('hz-theme'); if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t); } catch (e) {}</script>
    @vite(['resources/css/docs.css', 'resources/js/docs.js'])
</head>
<body data-search="{{ route('docs.search') }}">
<a class="d-skip" href="#content">Skip to content</a>

<header class="d-head">
    <div class="d-bar">
        <button type="button" class="d-icon d-menu" data-menu aria-expanded="false" aria-controls="d-side" aria-label="Menu"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
        <a class="d-brand" href="{{ route('site.home') }}" aria-label="{{ config('app.name') }} website"><img class="logo-light" src="{{ asset('brand/hizflow-logo-clear.svg') }}" width="1102" height="192" alt="{{ config('app.name') }}"><img class="logo-dark" src="{{ asset('brand/hizflow-logo-clear-reversed.svg') }}" width="1102" height="192" alt="{{ config('app.name') }}"></a>
        <button type="button" class="d-search-open" data-search-open><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg><span>Search...</span><kbd>Ctrl K</kbd></button>
        <div class="d-actions">
            <a class="d-link" href="{{ route('site.contact') }}">Support</a>
            <a class="d-open" href="{{ auth()->check() ? url('/settings/api-tokens') : route('login') }}">Open {{ config('app.name') }} <span aria-hidden="true">›</span></a>
            <button type="button" class="d-icon" data-theme-toggle aria-label="Switch between light and dark"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg></button>
        </div>
    </div>
    <nav class="d-tabs" aria-label="Sections">
        <a href="{{ route('docs') }}" @if($tab === 'docs') aria-current="page" @endif>Documentation</a>
        <a href="{{ route('docs.reference') }}" @if($tab === 'api') aria-current="page" @endif>API Reference</a>
        <a href="{{ route('api-docs') }}">Try it live</a>
    </nav>
</header>

<div class="d-shell">
    <aside class="d-side" id="d-side">
        <nav aria-label="Pages">
            @if ($tab === 'docs')
                @foreach (\App\Docs\Guides::PAGES as $group => $pages)
                    <h2>{{ $group }}</h2>
                    <ul>
                        @foreach ($pages as $key => [$name])
                            <li><a href="{{ route('docs.page', $key) }}" @if($slug === $key) aria-current="page" @endif>{{ $name }}</a></li>
                        @endforeach
                    </ul>
                @endforeach
            @else
                <h2>API Reference</h2>
                <ul><li><a href="{{ route('docs.reference') }}" @if($slug === '') aria-current="page" @endif>Overview</a></li></ul>
                <h2>Endpoints</h2>
                <ul>
                    @foreach ($refGroups as $g)
                        <li><a href="{{ route('docs.group', $g['slug']) }}" @if($slug === $g['slug']) aria-current="page" @endif>{{ $g['name'] }} <span class="d-count">{{ count($g['operations']) }}</span></a></li>
                    @endforeach
                </ul>
            @endif
        </nav>
    </aside>

    <main class="d-main" id="content">
        @yield('content')
    </main>

    <aside class="d-toc">@yield('toc')</aside>
</div>

<dialog class="d-search" data-search-dialog aria-label="Search the documentation">
    <input type="search" data-search-input placeholder="Search guides and endpoints" autocomplete="off" spellcheck="false" aria-label="Search guides and endpoints">
    <ul data-search-results></ul>
    <p data-search-empty hidden>Nothing found.</p>
</dialog>
</body>
</html>
