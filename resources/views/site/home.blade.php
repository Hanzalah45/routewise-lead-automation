@extends('layouts.site')

@section('head')
<script type="application/ld+json">{!! \App\Site\StructuredData::software() !!}</script>
@endsection

@section('content')
@php($signup = config('routewise.signup_enabled') && ! config('routewise.public_demo'))
<section class="hero">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <p class="eyebrow">Lead-to-CRM automation</p>
                <h1>Answer every lead fast. Lose none.</h1>
                <p class="lede mt-3">Routewise scores each new lead, sends it to the right person, starts a first-response clock and keeps your CRM in sync. Every decision comes with its reason.</p>
                <div class="cta-row">
                    @if($signup)
                        <a class="btn btn-saffron btn-lg" href="{{ route('register') }}">Start free trial</a>
                    @endif
                    <a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a demo</a>
                </div>
                <p class="fine mt-3">14 days free, no card. @if(config('routewise.public_demo'))<a href="{{ route('login') }}">Try the live demo</a>.@endif</p>
            </div>
            <div class="col-lg-6">
                <figure class="route-figure" role="img" aria-label="A new lead is scored, routed to an owner and written to the CRM while a response clock runs">
                    <svg viewBox="0 0 520 300" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                        <rect x="14" y="116" width="116" height="68" rx="10" fill="#1b2740" stroke="#2f3f60"/>
                        <text x="72" y="145" text-anchor="middle" fill="#fff" font-size="14" font-weight="600">New lead</text>
                        <text x="72" y="166" text-anchor="middle" fill="#aab4c9" font-size="11">form · webhook</text>
                        <path d="M130 150h46" stroke="#e8a317" stroke-width="3" stroke-linecap="round"/>
                        <rect x="176" y="116" width="116" height="68" rx="10" fill="#1b2740" stroke="#2f3f60"/>
                        <text x="234" y="145" text-anchor="middle" fill="#fff" font-size="14" font-weight="600">Score</text>
                        <text x="234" y="166" text-anchor="middle" fill="#aab4c9" font-size="11">rules you can read</text>
                        <path d="M292 150h30l24-62h50M346 150l24 62h50" stroke="#e8a317" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                        <rect x="396" y="56" width="110" height="64" rx="10" fill="#1b2740" stroke="#2f3f60"/>
                        <text x="451" y="84" text-anchor="middle" fill="#fff" font-size="13" font-weight="600">Right owner</text>
                        <text x="451" y="103" text-anchor="middle" fill="#aab4c9" font-size="11">region · capacity</text>
                        <rect x="396" y="180" width="110" height="64" rx="10" fill="#1b2740" stroke="#2f3f60"/>
                        <text x="451" y="208" text-anchor="middle" fill="#fff" font-size="13" font-weight="600">Your CRM</text>
                        <text x="451" y="227" text-anchor="middle" fill="#aab4c9" font-size="11">retried if it fails</text>
                        <circle cx="72" cy="52" r="22" stroke="#e8a317" stroke-width="3"/>
                        <path d="M72 38v14l9 6" stroke="#e8a317" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                        <text x="104" y="57" fill="#dfe5f1" font-size="12">first-response clock</text>
                    </svg>
                    <figcaption>The path every lead takes. This is a diagram of how the product works, not a customer screenshot.</figcaption>
                </figure>
            </div>
        </div>
    </div>
</section>

<section class="section band-paper">
    <div class="container">
        <p class="eyebrow">The problem</p>
        <h2 class="mb-3">Leads go cold in the gap between "received" and "answered".</h2>
        <div class="row g-4 mt-2">
            <div class="col-md-4"><div class="card-s"><span class="icon-s"><i class="bi bi-inbox"></i></span><h3>Lost in the inbox</h3><p>Form submissions land in email, a spreadsheet or a CRM nobody checks until Monday.</p></div></div>
            <div class="col-md-4"><div class="card-s"><span class="icon-s"><i class="bi bi-shuffle"></i></span><h3>Handed to the wrong person</h3><p>Without rules, the hot lead from Germany goes to whoever saw it first.</p></div></div>
            <div class="col-md-4"><div class="card-s"><span class="icon-s"><i class="bi bi-eye-slash"></i></span><h3>Nobody knows how fast you are</h3><p>If the first response is not timed, it cannot be improved.</p></div></div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <p class="eyebrow">How it works</p>
        <h2 class="mb-4">From form to follow-up in four steps</h2>
        <ol class="steps">
            <li><h3>Receive</h3><p>Leads arrive by signed webhook, so only your own forms and tools can create them. Duplicates and obvious spam are caught on the way in.</p></li>
            <li><h3>Score</h3><p>Plain rules add or subtract points. Open any lead and see exactly which rules fired.</p></li>
            <li><h3>Route</h3><p>The lead goes to an owner by region, segment and daily capacity. Reassign in one click.</p></li>
            <li><h3>Follow up</h3><p>A response deadline starts. If it is missed, the lead escalates and shows up on the dashboard.</p></li>
        </ol>
    </div>
</section>

<section class="section band-ink">
    <div class="container">
        <div class="row g-5 align-items-center">
            <div class="col-lg-6">
                <p class="eyebrow">Honest by design</p>
                <h2>We tell you what is real and what is simulated.</h2>
                <p class="lede mt-3">Most tools hide the gap between a demo and production. Routewise labels it.</p>
            </div>
            <div class="col-lg-6">
                <ul class="list-unstyled d-grid gap-3 mb-0">
                    <li><i class="bi bi-check-circle-fill text-warning me-2"></i><strong>Available:</strong> signed webhooks, scoring, routing, response clock, audit log, roles, the bundled sandbox CRM.</li>
                    <li><i class="bi bi-dash-circle-fill me-2" style="color:#aab4c9"></i><strong>Built, not yet run on a live account:</strong> HubSpot, Pipedrive, Zoho and WhatsApp adapters. Tested with faked responses.</li>
                    <li><i class="bi bi-circle me-2" style="color:#aab4c9"></i><strong>Planned:</strong> Slack alerts, Google Sheets export, billing.</li>
                </ul>
                <a class="btn btn-saffron mt-4" href="{{ route('site.integrations') }}">See every integration's status</a>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <p class="eyebrow">What is inside</p>
        <h2 class="mb-4">The parts that matter on day one</h2>
        <div class="row g-4">
            <div class="col-md-6 col-lg-4"><div class="card-s"><span class="icon-s"><i class="bi bi-sliders2"></i></span><h3>Explainable scoring</h3><p>Rules, weights and a simulator. No black box.</p></div></div>
            <div class="col-md-6 col-lg-4"><div class="card-s"><span class="icon-s"><i class="bi bi-stopwatch"></i></span><h3>Speed-to-lead SLA</h3><p>Business-hours aware deadlines, escalation and a source report.</p></div></div>
            <div class="col-md-6 col-lg-4"><div class="card-s"><span class="icon-s"><i class="bi bi-arrow-repeat"></i></span><h3>CRM sync that retries</h3><p>If the CRM is down, leads wait and retry with backoff instead of vanishing.</p></div></div>
            <div class="col-md-6 col-lg-4"><div class="card-s"><span class="icon-s"><i class="bi bi-people"></i></span><h3>Teams and roles</h3><p>Owner, admin, manager, member and viewer, with invitations.</p></div></div>
            <div class="col-md-6 col-lg-4"><div class="card-s"><span class="icon-s"><i class="bi bi-shield-lock"></i></span><h3>Separate workspaces</h3><p>Each customer's data is isolated, and tested to be.</p></div></div>
            <div class="col-md-6 col-lg-4"><div class="card-s"><span class="icon-s"><i class="bi bi-journal-text"></i></span><h3>Audit log</h3><p>Who invited, changed a role or removed a member, and when.</p></div></div>
        </div>
        <p class="mt-4"><a href="{{ route('site.features') }}">All features, including what is not built yet &rarr;</a></p>
    </div>
</section>

<section class="section band-paper">
    <div class="container text-center">
        <h2>Try it with sample leads in a couple of minutes.</h2>
        <p class="lede mx-auto mt-3">Start a free workspace, load clearly labelled sample data, and watch a lead get scored and routed.</p>
        <div class="cta-row justify-content-center d-flex flex-wrap gap-3 mt-4">
            @if($signup)<a class="btn btn-ink btn-lg" href="{{ route('register') }}">Start free trial</a>@endif
            <a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a demo</a>
        </div>
    </div>
</section>
@endsection
