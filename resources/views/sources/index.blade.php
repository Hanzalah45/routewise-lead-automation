@extends('layouts.shell')
@section('title', __('Lead sources'))

@php
    $admin = auth()->user()->isAdmin();
    $revealed = session('revealed', []);
    $first = $sources->first();
    $slug = $sources->firstWhere('slug', request('example'))?->slug ?? $first?->slug ?? 'website';
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3 disabled:cursor-not-allowed disabled:opacity-50';
    $copy = 'inline-flex h-9 shrink-0 items-center rounded-lg border border-line-strong px-2.5 text-[12.5px] font-medium text-ink-2 transition hover:bg-surface-3';
    $code = 'overflow-x-auto rounded-xl bg-surface-2 p-4 text-[12.5px] leading-5 text-ink-2';
    $samples = [
                ['curl', 'curl (command line)', "SECRET='whsec_your_secret'\nBODY='{\"name\":\"Ada Lovelace\",\"email\":\"ada@analytical.example\",\"company\":\"Analytical Engines\",\"message\":\"Pricing please\",\"consent\":true}'\nTS=\$(date +%s)\nSIG=\$(printf '%s.%s' \"\$TS\" \"\$BODY\" | openssl dgst -sha256 -hmac \"\$SECRET\" -hex | sed 's/^.* //')\n\ncurl -X POST {$base}/{$slug} \\\n  -H \"Content-Type: application/json\" \\\n  -H \"X-Routewise-Signature: t=\$TS,v1=\$SIG\" \\\n  -d \"\$BODY\""],
                ['node', 'Node.js', "import { createHmac } from 'node:crypto';\n\nconst body = JSON.stringify({ name: 'Ada Lovelace', email: 'ada@analytical.example', message: 'Pricing please', consent: true });\nconst t = Math.floor(Date.now() / 1000);\nconst v1 = createHmac('sha256', process.env.ROUTEWISE_SECRET).update(`\${t}.\${body}`).digest('hex');\n\nconst res = await fetch('{$base}/{$slug}', {\n  method: 'POST',\n  headers: { 'Content-Type': 'application/json', 'X-Routewise-Signature': `t=\${t},v1=\${v1}` },\n  body, // send the exact string you signed\n});\nconsole.log(res.status, await res.json());"],
                ['php', 'PHP', "\$body = json_encode(['name' => 'Ada Lovelace', 'email' => 'ada@analytical.example', 'message' => 'Pricing please', 'consent' => true]);\n\$t = time();\n\$v1 = hash_hmac('sha256', \$t.'.'.\$body, getenv('ROUTEWISE_SECRET'));\n\n\$ch = curl_init('{$base}/{$slug}');\ncurl_setopt_array(\$ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => \$body, CURLOPT_RETURNTRANSFER => true,\n    CURLOPT_HTTPHEADER => ['Content-Type: application/json', \"X-Routewise-Signature: t=\$t,v1=\$v1\"]]);\necho curl_exec(\$ch);"],
            ];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Lead sources') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Each source is a place leads come from: your website form, an ad platform, a partner. It gets its own address and its own signing secret. A request is refused unless it carries a valid, recent signature.') }}</p>
    </header>

    @unless ($admin)<p class="mx-5 mb-3 rounded-xl bg-surface-3 px-4 py-2.5 text-[13px] text-ink-2 md:mx-8" role="note">{{ __('Read-only. Only admins can create sources, rotate secrets or send test leads.') }}</p>@endunless

    {{-- For the person who is not a developer: the five ways a lead can get in, in plain words. The technical details are below. --}}
    <section class="mx-5 mb-4 rounded-2xl border border-line bg-surface p-5 md:mx-8" aria-label="{{ __('How to get your leads in') }}">
        <h2 class="text-[16px] font-semibold">{{ __('How do I get my leads in?') }}</h2>
        <p class="mt-1 max-w-2xl text-[13.5px] text-ink-2">{{ __('Pick what fits you. You can use more than one, and nothing here needs you to write code yourself.') }}</p>
        <ul class="mt-4 grid gap-4 md:grid-cols-2" role="list">
            <li><p class="text-[14px] font-medium">{{ __('I want an enquiry form on my website') }}</p><p class="mt-0.5 text-[13px] text-ink-3">@if ($first)Open <a href="{{ route('sources.connect', $first) }}" class="font-medium text-accent underline">{{ __('Set up a website form') }}</a>, switch it on and copy the code. Paste it on your website, or send it to whoever looks after it. Every enquiry then lands here by itself.@else Create a source below first, then switch its website form on.@endif</p></li>
            <li><p class="text-[14px] font-medium">{{ __('I run Google or Facebook and Instagram ads with a lead form') }}</p><p class="mt-0.5 text-[13px] text-ink-3">@if ($first)Open <a href="{{ route('sources.connect', $first) }}" class="font-medium text-accent underline">{{ __('Connect a source') }}</a> and follow the steps for Google Ads or Facebook. Each person who fills in your ad form arrives here within seconds.@else Create a source below first, then connect your ads to it.@endif</p></li>
            <li><p class="text-[14px] font-medium">{{ __('My web developer already has a form') }}</p><p class="mt-0.5 text-[13px] text-ink-3">{{ __('Send the note below. They connect it once with a signed request.') }}</p></li>
            <li><p class="text-[14px] font-medium">{{ __('I use Zapier, Make or a similar tool') }}</p><p class="mt-0.5 text-[13px] text-ink-3">{{ __('Add a "Webhooks" step, paste the address and secret from the source below, and send the person\'s name, email or phone and message.') }}</p></li>
            <li><p class="text-[14px] font-medium">{{ __('I get enquiries one at a time') }}</p><p class="mt-0.5 text-[13px] text-ink-3"><a href="{{ route('leads.create') }}" class="font-medium text-accent underline">{{ __('Add a lead by hand') }}</a>{{ __('. It is scored, given an owner and a reply deadline like any other.') }}</p></li>
            <li><p class="text-[14px] font-medium">{{ __('I already have a spreadsheet') }}</p><p class="mt-0.5 text-[13px] text-ink-3"><a href="{{ route('leads.import') }}" class="font-medium text-accent underline">{{ __('Import it as a CSV file') }}</a>{{ __('. You see what will happen before anything is saved.') }}</p></li>
        </ul>
        @if (! $first)
            <p class="mt-5 rounded-xl bg-surface-2 px-4 py-3 text-[13px] text-ink-2" role="note"><b class="font-medium text-ink">{{ __('Start here:') }}</b> {{ __('create your first source in the box called "New source" (give it a name like "Website enquiry form"). A ready-made note for your web developer then appears in this space.') }}</p>
        @else
            <p class="mt-5 text-[13px] font-medium">{{ __('Note to send to your web developer') }}</p>
            <div class="mt-1.5" x-data="copyBtn" data-target="dev-note">
                <pre id="dev-note" class="whitespace-pre-wrap break-words rounded-xl bg-surface-2 p-4 text-[13px] leading-5 text-ink-2">Hello,

Please connect our website enquiry form to HizFlow, so each new enquiry is sent there the moment it is submitted.

Send a signed POST request to: {{ $base }}/{{ $slug }}
Fields: name, email or phone (one is required), company, message, consent.
The signing steps, the secret and ready-made examples (curl, Node.js, PHP) are on this page: {{ url()->current() }}

Thank you.</pre>
                <button type="button" class="{{ $copy }} mt-2" x-on:click="copy" aria-label="{{ __('Copy the note for your web developer') }}"><span x-text="label">{{ __('Copy the note') }}</span></button>
            </div>
            <p class="mt-2 text-[12.5px] text-ink-3">{{ __('Your developer needs to be able to sign in here to see the secret, or you can send it to them yourself: it is shown once when a source is created.') }}</p>
        @endif
    </section>

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <div class="min-w-0 flex-1">
            <h2 class="px-5 pt-5 pb-2 text-[12px] font-medium uppercase tracking-[.08em] text-ink-3 md:px-8">Sources · {{ $sources->count() }}</h2>
            @forelse ($sources as $s)
                <section class="border-t border-line px-5 py-5 md:px-8" aria-label="{{ $s->name }}">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h3 class="text-[16px] font-semibold">{{ $s->name }}</h3>
                        @if ($s->active)<span class="rounded-full bg-ok-soft px-2.5 py-1 text-[12.5px] font-medium text-ok">{{ __('Accepting leads') }}</span>@else<span class="rounded-full bg-late-soft px-2.5 py-1 text-[12.5px] font-medium text-late">{{ __('Paused: refusing leads') }}</span>@endif
                        <span class="text-[13px] text-ink-3">{{ number_format($s->leads_count) }} {{ $s->leads_count === 1 ? 'lead' : 'leads' }} · {{ $s->last_used_at ? 'last used '.$s->last_used_at->diffForHumans() : 'never used' }}</span>
                    </div>

                    @php $hs = $health[$s->id] ?? null; @endphp
                    @if ($hs)<p class="mt-3 text-[13px] {{ $hs['problem'] ? 'rounded-xl bg-late-soft px-3 py-2 text-late' : 'text-ink-2' }}" @if ($hs['problem']) role="alert" @endif><b class="font-medium">{{ __('Connection:') }}</b> {{ $hs['text'] }}</p>@endif
                    <p class="mt-3 text-[13px] text-ink-2">{{ __('Website form:') }} <b class="font-medium">{{ $s->form_enabled ? 'on' : 'off' }}</b> · <a href="{{ route('sources.connect', $s) }}" class="font-medium text-accent underline">{{ $s->form_enabled ? 'Manage the website form' : 'Set up a website form' }}</a></p>

                    <p class="mt-4 text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Address to send leads to') }}</p>
                    <div class="mt-1.5 flex items-center gap-2" x-data="copyBtn" data-target="ep-{{ $s->id }}">
                        <code id="ep-{{ $s->id }}" class="min-w-0 flex-1 break-all rounded-lg bg-surface-2 px-3 py-2 text-[12.5px] text-ink">POST {{ $base }}/{{ $s->slug }}</code>
                        <button type="button" class="{{ $copy }}" x-on:click="copy" aria-label="Copy the address of {{ $s->name }}"><span x-text="label">{{ __('Copy') }}</span></button>
                    </div>

                    <p class="mt-4 text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Signing secret') }}</p>
                    @if (isset($revealed[$s->id]))
                        <div class="mt-1.5 flex items-center gap-2" x-data="copyBtn" data-target="sec-{{ $s->id }}">
                            <code id="sec-{{ $s->id }}" class="min-w-0 flex-1 break-all rounded-lg bg-warn-soft px-3 py-2 text-[12.5px] text-ink">{{ $revealed[$s->id] }}</code>
                            <button type="button" class="{{ $copy }}" x-on:click="copy" aria-label="Copy the secret of {{ $s->name }}"><span x-text="label">{{ __('Copy') }}</span></button>
                        </div>
                        <p class="mt-1.5 text-[12.5px] text-warn" role="alert">{{ __('Shown once. Store it in your sender now. After you leave this page only the last four characters are visible.') }}</p>
                    @else
                        <p class="mt-1.5 clock text-[13px] text-ink-2">{{ $s->maskedSecret() }}</p>
                    @endif

                    @if ($admin)
                        <div class="mt-4 flex flex-wrap items-start gap-2">
                            <form method="post" action="{{ route('sources.test', $s) }}" x-data="busyForm" @submit="start" data-busy="Sending…">@csrf<button type="submit" class="{{ $btn }}" @disabled(! $s->active) title="{{ $s->active ? 'Adds a real lead called Test Lead: it is scored, given an owner and its reply timer starts, like any lead' : 'Resume this source first' }}">Send test lead</button></form>
                            @if ($s->active)<x-ui.confirm-delete :action="route('sources.toggle', $s)" method="POST" :message="'Pause '.$s->name.'? Leads sent to it are refused until you resume it.'" label="{{ __('Pause') }}" confirm="{{ __('Yes, pause it') }}"/>@else<form method="post" action="{{ route('sources.toggle', $s) }}">@csrf<button type="submit" class="{{ $btn }}">{{ __('Resume') }}</button></form>@endif
                            @if (($s->leads_count ?? 1) === 0)<x-ui.confirm-delete :action="route('sources.destroy', $s)" :message="'Delete '.$s->name.'? It has no leads yet. This cannot be undone.'" label="{{ __('Delete') }}"/>@endif
                            <x-ui.confirm-delete :action="route('sources.rotate', $s)" method="POST" message="{{ __('A new secret is made and the current one stops working immediately. Update the sender straight after.') }}" label="{{ __('Rotate secret') }}" confirm="{{ __('Yes, rotate secret') }}"/>
                        </div>
                    @endif
                </section>
            @empty
                <div class="border-t border-line px-6 py-20 text-center"><p class="text-[15px] font-medium">{{ __('No sources yet.') }}</p><p class="mt-1 text-[13px] text-ink-3">{{ $admin ? 'Create one with the form (beside this list, or below it on a small screen) to get an address and a secret.' : 'An admin has to create one.' }}</p></div>
            @endforelse
        </div>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[360px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('New source and help') }}">
            @if ($admin)
                <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('New source') }}</h2>
                <form method="post" action="{{ route('sources.store') }}" novalidate class="mt-4 grid gap-4">@csrf
                    <x-ui.f-input name="name" minlength="2" label="{{ __('Name') }}" required maxlength="80" placeholder="{{ __('e.g. LinkedIn lead gen forms') }}" hint="{{ __('Makes an address and a secret. The secret is shown once.') }}"/>
                    <button type="submit" class="h-11 rounded-xl bg-accent text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Create source') }}</button>
                </form>
            @endif

            <h2 class="{{ $admin ? 'mt-8 ' : '' }}text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Answers you will get back') }}</h2>
            <dl class="mt-3 grid gap-2 text-[13px]">
                @foreach ([['201', 'Accepted. A lead was created.'], ['200', 'Already known: same external id, nothing new created.'], ['401', 'Signature wrong or too old.'], ['403', 'The source is paused.'], ['404', 'No such source.'], ['413', 'Request too large.'], ['422', 'Invalid fields.'], ['429', 'Too many requests. Try again shortly.']] as [$code200, $what])
                    <div class="flex gap-3"><dt class="clock w-9 shrink-0 font-semibold">{{ $code200 }}</dt><dd class="text-ink-2">{{ $what }}</dd></div>
                @endforeach
            </dl>
            <h2 class="mt-8 text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Fields you can send') }}</h2>
            <p class="mt-2 text-[13px] text-ink-2">{{ __('An email or a phone number (one is required), a name or first and last name, company, job title, country, message, consent, external id. Anything else is kept with the lead, not thrown away.') }}</p>
            <h2 class="mt-8 text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Sending the same lead twice') }}</h2>
            <p class="mt-2 text-[13px] text-ink-2">{{ __('Put') }} <span class="clock">{{ __('external_id') }}</span> {{ __('in the body, or an') }} <span class="clock">{{ __('Idempotency-Key') }}</span> {{ __('header. The same value from the same source returns the first lead and creates nothing new.') }}</p>
        </aside>
    </div>

    <section class="shrink-0 border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('How to sign a request') }}">
        <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('How to sign a request') }}</h2>
        <p class="mt-2 max-w-3xl text-[13.5px] text-ink-2">{{ __('Send the header') }} <span class="clock text-ink">X-Routewise-Signature: t=&lt;unix seconds&gt;,v1=&lt;hex&gt;</span>. <span class="clock text-ink">v1</span> {{ __('is the HMAC-SHA256 of') }} <span class="clock text-ink">&quot;&lt;t&gt;.&lt;raw body&gt;&quot;</span> made with the source's secret. A request whose time is more than {{ number_format($tolerance) }} seconds away from the server's clock is refused.</p>

        @if ($sources->count() > 1)
            <form method="get" action="{{ route('sources.index') }}" class="mt-3 flex flex-wrap items-center gap-2" x-data="autoSubmit">
                <label class="text-[13px] font-medium text-ink-2" for="example-source">{{ __('Show the examples for') }}</label>
                <select id="example-source" name="example" @change="submit" class="h-10 rounded-xl border border-line bg-surface px-3 text-[13.5px] text-ink-2 outline-none focus:border-accent">@foreach ($sources as $s)<option value="{{ $s->slug }}" @selected($slug === $s->slug)>{{ $s->name }}</option>@endforeach</select>
                <button type="submit" class="sr-only">{{ __('Show') }}</button>
            </form>
        @endif
        <div class="mt-4 grid max-w-4xl gap-3">
            @foreach ($samples as $i => [$id, $title, $snippet])
                <details class="min-w-0 rounded-2xl border border-line" @if ($i === 0) open @endif>
                    <summary class="flex h-11 cursor-pointer list-none items-center justify-between px-4 text-[14px] font-medium">{{ $title }}<span class="text-[12.5px] font-normal text-ink-3">{{ __('Open to copy') }}</span></summary>
                    <div class="border-t border-line p-3" x-data="copyBtn" data-target="c-{{ $id }}">
                        <div class="mb-2 flex justify-end"><button type="button" class="{{ $copy }}" x-on:click="copy" aria-label="Copy the {{ $title }} example"><span x-text="label">{{ __('Copy') }}</span></button></div>
                        <pre id="c-{{ $id }}" class="{{ $code }}" tabindex="0">{{ $snippet }}</pre>
                    </div>
                </details>
            @endforeach
        </div>
    </section>
</div>
@endsection
