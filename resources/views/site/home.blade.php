@extends('layouts.site')

@section('head')
<script type="application/ld+json">{!! \App\Site\StructuredData::software() !!}</script>
<script type="application/ld+json">{!! \App\Site\StructuredData::organization() !!}</script>
<link rel="preload" as="image" href="{{ asset('images/product/lead-escalated-1600.webp') }}" imagesrcset="{{ asset('images/product/lead-escalated-800.webp') }} 800w, {{ asset('images/product/lead-escalated-1600.webp') }} 1600w" imagesizes="(min-width: 992px) 58vw, 100vw">
@endsection

@section('content')
@php($signup = config('routewise.signup_enabled') && ! config('routewise.public_demo'))

<section class="hero">
    <div class="wrap">
        <div class="hero-grid">
            <div>
                <p class="label">Lead response, routing and proof</p>
                <h1>Every lead answered by the right person, <em>on the clock.</em></h1>
                <p class="lede">Routewise scores each new lead, routes it to an owner, starts a first-response deadline and saves it into your own CRM inside Routewise. Every decision keeps its reason.</p>
                <div class="cta-row">
                    @if($signup)<a class="btn btn-ink btn-lg" href="{{ route('register') }}">Start free trial</a>@endif
                    <a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a demo</a>
                </div>
                <p class="fine mt-3">14 days free, no card. @if(config('routewise.public_demo'))<a href="{{ route('login') }}">Open the live demo</a>.@endif</p>
            </div>
            <div class="hero-plate">
                <x-site.plate image="lead-escalated" :eager="true" :pins="[[96.2, 33.6], [63.5, 69], [96.2, 52.8]]" alt="The Routewise lead record for a hot lead whose first-response deadline has been escalated, showing the contact, a reading of the message and the assigned owner">
                    <b>Fig. 1</b> A lead record in the Routewise app, with demo data. The three marked areas are explained below.
                </x-site.plate>
            </div>
        </div>
        <ol class="legend cols mt-5" style="margin-top:3rem">
            <li><span><b>The clock</b>Who owes the first contact, by when, and what happened when the deadline was missed.</span></li>
            <li><span><b>The reading</b>Intent, urgency, budget and timeline pulled from the message by rules, labelled as not AI.</span></li>
            <li><span><b>The owner</b>Who it was routed to, and the CRM record it became, in the same place.</span></li>
        </ol>
        <div class="facts">
            <div><b>Signed intake</b><span>HMAC signature and timestamp on every lead.</span></div>
            <div><b>Explainable scoring</b><span>Rules you can read, with a simulator.</span></div>
            <div><b>Business-hours clock</b><span>Deadlines that respect when the office is open.</span></div>
            <div><b>Audit log</b><span>Who invited, changed and removed, and when.</span></div>
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="01" title="The gap between received and answered" />
        <div class="split">
            <p class="statement">Most leads are not lost to a bad product. They are lost to a <em>slow, unmeasured</em> first reply.</p>
            <div class="stack-lg">
                <p>A form submission lands in an inbox, a spreadsheet or a CRM nobody opens until Monday. The hottest lead goes to whoever saw it first. Nobody can say how long people actually waited, so nobody can improve it.</p>
                <p>Routewise puts one rule in that gap: a lead has an owner and a deadline from the moment it arrives, and a missed deadline is recorded, not forgotten.</p>
            </div>
        </div>
    </div>
</section>

<section class="section on-paper-2 rule-top">
    <div class="wrap">
        <x-site.section-head no="02" title="A lead's first minutes, step by step" />
        <ol class="rail">
            <li class="hot"><div class="t">00:00</div><h3>Received</h3><p>A signed request from the website form. The signature and timestamp are checked and duplicates are linked.</p></li>
            <li class="hot"><div class="t">00:01</div><h3>Scored</h3><p>Company email, senior title and buying words add points. The result is a tier, with the reasons attached.</p></li>
            <li><div class="t">00:02</div><h3>Routed</h3><p>An owner is chosen by region, segment and daily capacity. A buying-intent lead gets a five-minute fast-track deadline.</p></li>
            <li class="late"><div class="t">00:07</div><h3>Missed, then escalated</h3><p>No first contact: the lead moves to the next best owner, the manager is alerted, and the record keeps the miss.</p></li>
        </ol>
        <p class="fine mt-4">Illustrative sequence using the product's default deadlines. Every deadline, rule and working-hours window is configurable.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="03" title="Read the reasons, change the rules" />
        <div class="split flip">
            <x-site.plate image="scoring" :pins="[[55, 36.6], [74, 72.2], [95.6, 83.7]]" alt="The Routewise scoring rules page: a list of rules with point values and switches, and a panel that scores a sample lead and lists the rules that fired">
                <b>Fig. 2</b> Scoring rules, with the simulator that scores a made-up lead and lists every rule that fired.
            </x-site.plate>
            <div>
                <ol class="legend" style="margin-top:0">
                    <li><span><b>Plain rules, plain numbers</b>Each rule adds or removes points. Change a value and see the effect before you save.</span></li>
                    <li><span><b>A tier, not a mystery</b>Hot from 70 points, warm from 35. Spam signals override the tier.</span></li>
                    <li><span><b>The working shown</b>Every lead keeps the list of rules that fired, so a salesperson can see why it was ranked where it was.</span></li>
                </ol>
                <p class="mt-4"><a class="link-arrow" href="{{ route('site.platform') }}#scoring">How scoring works</a></p>
            </div>
        </div>
    </div>
</section>

<section class="section on-paper-2 rule-top">
    <div class="wrap">
        <x-site.section-head no="04" title="Then it lives in your own CRM" />
        <div class="split">
            <div class="stack-lg">
                <p class="statement">No outside CRM <em>required.</em></p>
                <p>A lead that passes intake becomes a contact, a company and a deal in your workspace, once, with no duplicates. Move deals across a pipeline you can rename, add notes and tasks, import or export contacts as CSV, and let simple automations create the follow-up task for you.</p>
                <p class="fine">It is an early CRM: contacts, companies, deals and tasks, with no email sync, custom fields or mobile app yet.</p>
                <p><a class="link-arrow" href="{{ route('site.platform') }}#crm">See the CRM</a></p>
            </div>
            <x-site.plate image="deals" :pins="[[27.5, 35], [27.7, 54], [61.7, 36]]" alt="The Routewise deals board with columns for New, Qualified, Proposal, Negotiation and Won, each with its deal count, total value and weighted value, and deal cards with a stage menu">
                <b>Fig. 3</b> The deals board on demo data: totals per stage, and a menu on every card to move it.
            </x-site.plate>
        </div>
    </div>
</section>

<section class="section on-ink">
    <div class="wrap">
        <x-site.section-head no="05" title="What is real, what is built, what is planned" />
        <div class="ledger">
            <div>
                <span class="mark mark-available">Available</span>
                <ul><li>Signed webhook intake</li><li>Scoring, routing and the response clock</li><li>Duplicate and spam handling</li><li>Built-in CRM: contacts, companies, deals, tasks</li><li>Pipeline report and rule-based automations</li><li>Teams, roles and an audit log</li><li>Separate workspaces for each customer</li></ul>
            </div>
            <div>
                <span class="mark mark-built">Built, not yet live-tested</span>
                <ul><li>WhatsApp Business (Cloud API)</li><li>Optional AI reading of messages</li></ul>
                <p class="fine mt-3">Written to the providers' documentation and tested with faked responses, not on a live account.</p>
            </div>
            <div>
                <span class="mark mark-planned">Planned</span>
                <ul><li>Forecasting beyond the weighted view</li><li>A visual workflow builder</li><li>Email sync and custom fields in the CRM</li><li>Online payment for paid plans</li></ul>
            </div>
        </div>
        <p class="mt-4"><a class="link-arrow" href="{{ route('site.integrations') }}">Every integration and its status</a></p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="06" title="Where it fits" />
        <div class="on-ink" style="background:transparent">
            <div style="background:var(--ink);padding:0 clamp(1.25rem, 3vw, 2.5rem)">
                <a class="serif-row" href="{{ route('site.solutions') }}#agencies"><span class="n">01</span><span class="t">Agencies running leads for clients</span><span class="d">A workspace per client, so rules and reports never mix.</span></a>
                <a class="serif-row" href="{{ route('site.solutions') }}#real-estate"><span class="n">02</span><span class="t">Real estate and local services</span><span class="d">Route by region and capacity before another agency answers.</span></a>
                <a class="serif-row" href="{{ route('site.solutions') }}#software-sales"><span class="n">03</span><span class="t">Software sales teams</span><span class="d">Separate buyers from students and spam, then time the reply.</span></a>
                <a class="serif-row" href="{{ route('site.solutions') }}#revenue-leaders" style="border-bottom:0"><span class="n">04</span><span class="t">Revenue leaders</span><span class="d">See response time by source, and where leads wait.</span></a>
            </div>
        </div>
    </div>
</section>

@include('site.partials.closing')
@endsection
