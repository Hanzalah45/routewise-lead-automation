<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $localeDir ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Book a time')</title>
    <style>
        :root { --bg: #f7f6f2; --fg: #1d1d1b; --muted: #5c5b55; --ok: #1f7a4d; --bad: #b3261e; --card: #fff; --line: #e4e1d8; --accent: #2a4d3e; --accent-ink: #fff; color-scheme: light; }
        @media (prefers-color-scheme: dark) { :root { --bg: #17171a; --fg: #f1f0ec; --muted: #a9a79f; --ok: #5ac38b; --bad: #f2877f; --card: #202024; --line: #34343a; --accent: #7fd0a8; --accent-ink: #10231a; color-scheme: dark; } }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--fg); font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; padding: 24px max(16px, env(safe-area-inset-right)) 48px max(16px, env(safe-area-inset-left)); }
        main { max-width: 560px; margin: 0 auto; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 16px; padding: 22px; }
        h1 { font-size: 24px; line-height: 1.25; margin: 0 0 4px; text-wrap: balance; }
        h2 { font-size: 15px; margin: 22px 0 8px; }
        p { margin: 0 0 10px; color: var(--muted); overflow-wrap: anywhere; }
        .brand { font-size: 13px; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); margin: 0 0 6px; }
        label { display: block; font-size: 14px; font-weight: 600; margin: 14px 0 6px; }
        input[type=text], input[type=email], input[type=tel], textarea { width: 100%; min-height: 44px; border: 1px solid var(--line); border-radius: 12px; background: var(--bg); color: var(--fg); padding: 10px 12px; font: inherit; }
        input:focus-visible, textarea:focus-visible, summary:focus-visible, button:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        .err { color: var(--bad); font-size: 14px; margin: 6px 0 0; }
        .alert { border: 1px solid var(--bad); border-radius: 12px; padding: 10px 12px; color: var(--bad); margin: 0 0 14px; }
        .ok { color: var(--ok); }
        details { border: 1px solid var(--line); border-radius: 12px; margin: 0 0 8px; padding: 0 14px; }
        summary { cursor: pointer; font-weight: 600; padding: 12px 0; min-height: 44px; }
        .slots { display: flex; flex-wrap: wrap; gap: 8px; padding: 0 0 14px; }
        .slot { margin: 0; position: relative; }
        .slot input { position: absolute; opacity: 0; pointer-events: none; }
        .slot span { display: inline-flex; align-items: center; min-height: 44px; padding: 0 14px; border: 1px solid var(--line); border-radius: 12px; font-weight: 600; cursor: pointer; }
        .slot input:checked + span { background: var(--accent); color: var(--accent-ink); border-color: var(--accent); }
        .slot input:focus-visible + span { outline: 2px solid var(--accent); outline-offset: 2px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; padding: 0 22px; border: 0; border-radius: 12px; background: var(--accent); color: var(--accent-ink); font: inherit; font-weight: 600; cursor: pointer; width: 100%; margin-top: 18px; }
        .btn.quiet { background: transparent; color: var(--fg); border: 1px solid var(--line); width: auto; margin-top: 4px; }
        .agree { display: flex; gap: 10px; align-items: flex-start; font-weight: 400; margin-top: 16px; }
        .agree input { margin-top: 4px; width: 20px; height: 20px; flex: none; }
        .hp { position: absolute; width: 0; height: 0; opacity: 0; overflow: hidden; pointer-events: none; }
        dl { margin: 12px 0; display: grid; grid-template-columns: auto 1fr; gap: 6px 14px; }
        dt { color: var(--muted); }
        dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
        .light { font-weight: 400; color: var(--muted); }
    </style>
</head>
<body>
<main>@yield('content')</main>
</body>
</html>
