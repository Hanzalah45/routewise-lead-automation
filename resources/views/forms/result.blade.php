<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $localeDir ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $ok ? 'Thank you' : 'Message not sent' }}</title>
    <style>
        :root { --bg: #f7f6f2; --fg: #1d1d1b; --muted: #5c5b55; --ok: #1f7a4d; --bad: #b3261e; --card: #fff; --line: #e4e1d8; color-scheme: light; }
        @media (prefers-color-scheme: dark) { :root { --bg: #17171a; --fg: #f1f0ec; --muted: #a9a79f; --ok: #5ac38b; --bad: #f2877f; --card: #202024; --line: #34343a; color-scheme: dark; } }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: var(--bg); color: var(--fg); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; padding: 24px; }
        main { max-width: 440px; background: var(--card); border: 1px solid var(--line); border-radius: 16px; padding: 28px; text-align: center; }
        h1 { font-size: 22px; margin: 0 0 8px; color: {{ $ok ? 'var(--ok)' : 'var(--bad)' }}; }
        p { margin: 0; color: var(--muted); }
        a { color: inherit; }
    </style>
</head>
<body>
<main role="{{ $ok ? 'status' : 'alert' }}">
    <h1>{{ $ok ? 'Thank you' : 'Your message was not sent' }}</h1>
    <p>{{ $message }}</p>
    @unless ($ok)<p style="margin-top:16px">@if (! empty($back))<a href="{{ $back }}">{{ __('Go back and try again') }}</a>@else Use your browser's back button to correct it and try again.@endif</p>@endunless
</main>
</body>
</html>
