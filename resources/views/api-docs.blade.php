<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>API reference · {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @vite(['resources/js/api-docs.js'])
</head>
<body style="margin:0;background:#fff">
<header style="display:flex;gap:1rem;align-items:center;justify-content:space-between;padding:0.8rem 1.25rem;background:#123f31;color:#fff;font:600 15px system-ui">
    <span style="display:flex;align-items:center;gap:.6rem"><img src="{{ asset('favicon.svg') }}" alt="" width="26" height="26" style="border-radius:6px;outline:1px solid #ffffff40">{{ config('app.name') }} · API reference</span>
    <span style="font-weight:400">
        <a href="{{ route('site.home') }}" style="color:#cfe3d8">Website</a>
        &nbsp;·&nbsp;
        <a href="{{ route('docs') }}" style="color:#cfe3d8">Documentation</a>
        &nbsp;·&nbsp;
        <a href="{{ url('/api/openapi.json') }}" style="color:#cfe3d8">openapi.json</a>
        &nbsp;·&nbsp;
        <a href="{{ url('/settings/api-tokens') }}" style="color:#cfe3d8">Make a token</a>
    </span>
</header>
<div id="swagger" data-spec="{{ url('/api/openapi.json') }}"></div>
</body>
</html>
