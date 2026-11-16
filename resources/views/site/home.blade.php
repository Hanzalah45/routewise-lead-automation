@extends('layouts.site')

@section('head')
<script type="application/ld+json">{!! \App\Site\StructuredData::software() !!}</script>
<script type="application/ld+json">{!! \App\Site\StructuredData::organization() !!}</script>
@endsection

@section('content')
@php($signup = config('routewise.signup_enabled') && ! config('routewise.public_demo'))

<section class="hero hero-room">
    <div class="wrap">
        <div class="hero-top">
            <div>
                <p class="label">Lead response, routing and proof</p>
                <h1>Every lead answered by the right person, <em>on the clock.</em></h1>
            </div>
            <div>
                <p class="lede">Routewise scores each new lead, routes it to an owner, starts a first-response deadline and saves it into your own CRM inside Routewise. Every decision keeps its reason.</p>
                <div class="cta-row">
                    @if($signup)<a class="btn btn-ink btn-lg" href="{{ route('register') }}">Start free trial</a>@endif
                    <a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a demo</a>
                </div>
                <p class="fine mt-3">14 days free, no card asked. @if(config('routewise.public_demo'))<a href="{{ route('login') }}">Open the live demo</a>.@endif</p>
            </div>
        </div>
        @include('site.partials.control-room')
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div class="hero-shot" style="margin-top:0">
            <x-site.plate image="lead-escalated" sizes="(min-width: 1240px) 1160px, 100vw" alt="The Routewise lead record for a hot lead whose first-response deadline was missed and escalated, showing the contact, a reading of the message and the assigned owner">
                The real thing, with demo data: a lead record in the Routewise app, with the deadline, what happened when it was missed, the reading of the message, and the owner.
            </x-site.plate>
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <div class="split">
            <p class="statement">Most leads are not lost to a bad product. They are lost to a <em>slow, unmeasured</em> first reply.</p>
            <div class="stack-lg">
                <p>A form submission lands in an inbox, a spreadsheet or a CRM nobody opens until Monday. The hottest lead goes to whoever saw it first. Nobody can say how long people actually waited, so nobody can improve it.</p>
                <p>Routewise puts one rule in that gap: a lead has an owner and a deadline from the moment it arrives, and a missed deadline is recorded, not forgotten.</p>
            </div>
        </div>
    </div>
</section>

<section class="section on-ink">
    <div class="wrap">
        <x-site.section-head title="A lead's first minutes, step by step" />
        <ol class="rail">
            <li class="hot"><div class="t">00:00</div><h3>Received</h3><p>A signed request from the website form. The signature and timestamp are checked and duplicates are linked.</p></li>
            <li class="hot"><div class="t">00:01</div><h3>Scored</h3><p>Company email, senior title and buying words add points. The result is a tier, with the reasons attached.</p></li>
            <li><div class="t">00:02</div><h3>Routed</h3><p>An owner is chosen by region, segment and daily capacity. A buying-intent lead gets a five-minute fast-track deadline.</p></li>
            <li class="late"><div class="t">00:07</div><h3>Missed, then escalated</h3><p>No first contact: the lead moves to the next best owner and the record keeps the miss. The people you chose are told by email, and by Slack or WhatsApp where you have connected them; every alert is also listed in the app's outbox.</p></li>
        </ol>
        <p class="fine mt-4">The sequence follows the product's default deadlines; every deadline, rule and working-hours window can be changed.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head title="What it does today" />

        <div class="tour-row split flip">
            <x-site.plate image="scoring" sizes="(min-width: 992px) 700px, 100vw" alt="The Routewise scoring rules page: a list of rules with point values and switches, and a panel that scores a sample lead and lists the rules that fired">
                Scoring rules, with the simulator that scores a made-up lead and lists every rule that fired.
            </x-site.plate>
            <div>
                <h3>Know which leads matter, and why</h3>
                <p>Each rule adds or removes points. Change a value and test it on a sample lead before you save.</p>
                <ul class="points">
                    <li><b>Plain rules, plain numbers</b><span>Hot from 70 points, warm from 35. Spam signals override the tier.</span></li>
                    <li><b>The working shown</b><span>Every lead keeps the list of rules that fired, so a salesperson can see why it was ranked where it was.</span></li>
                </ul>
                <p class="mt-4"><a class="link-arrow" href="{{ route('site.platform') }}#scoring">How scoring works</a></p>
            </div>
        </div>

        <div class="tour-row split">
            <div>
                <h3>Make sure somebody answers</h3>
                <p>Each lead has an owner and a first-contact deadline. When the deadline passes, the lead moves on instead of waiting.</p>
                <ul class="points">
                    <li><b>Deadlines you set</b><span>By tier, with a fast track for buying intent and optional working hours.</span></li>
                    <li><b>Escalation, recorded</b><span>A missed deadline reassigns the lead to the next best owner when one has capacity, and stays on the record even if the reply comes late.</span></li>
                </ul>
                <p class="mt-4"><a class="link-arrow" href="{{ route('site.platform') }}#routing">How the response clock works</a></p>
            </div>
            <x-site.plate image="sla" sizes="(min-width: 992px) 700px, 100vw" alt="The Routewise response SLA settings: first-contact deadlines per tier, a second window after reassignment, business hours, and a plain description of how escalation works">
                Response SLA settings: the deadlines, working hours and how escalation works, in one screen.
            </x-site.plate>
        </div>

        <div class="tour-row split flip">
            <x-site.plate image="deals" sizes="(min-width: 992px) 700px, 100vw" alt="The Routewise deals board with columns for New, Qualified, Proposal, Negotiation and Won, each with its deal count, total value and weighted value, and deal cards with a stage menu">
                The deals board on demo data: totals per stage, and a menu on every card to move it.
            </x-site.plate>
            <div>
                <h3>Keep the record in one place</h3>
                <p>A lead that passes intake becomes a contact, a company and a deal in your workspace, once, with no duplicates.</p>
                <ul class="points">
                    <li><b>A pipeline you can edit</b><span>Rename stages, set probabilities, add notes, calls, meetings and tasks.</span></li>
                    <li><b>Early, and plain about it</b><span>No email sync, custom fields or mobile app yet. Contacts import and export as CSV.</span></li>
                </ul>
                <p class="mt-4"><a class="link-arrow" href="{{ route('site.platform') }}#crm">See the CRM</a></p>
            </div>
        </div>
    </div>
</section>

<section class="section on-paper-2 rule-top">
    <div class="wrap">
        <x-site.section-head title="Everything below works today" />
        <div class="cap-grid">
            <div><h3>Signed intake</h3><p>Any form or tool that can send a signed request. Duplicates are linked, spam is flagged.</p><a class="link-arrow" href="{{ route('site.integrations') }}">Integrations</a></div>
            <div><h3>Scoring</h3><p>Rules, tiers and a simulator, with the fired rules kept on every lead.</p><a class="link-arrow" href="{{ route('site.platform') }}#scoring">Scoring</a></div>
            <div><h3>Routing</h3><p>By region, segment and daily capacity, with reassignment.</p><a class="link-arrow" href="{{ route('site.platform') }}#routing">Routing</a></div>
            <div><h3>Response clock</h3><p>Deadlines per tier, working hours and escalation, with a source report.</p><a class="link-arrow" href="{{ route('site.platform') }}#routing">Response clock</a></div>
            <div><h3>Built-in CRM</h3><p>Contacts, companies, deals, tasks and CSV import and export.</p><a class="link-arrow" href="{{ route('site.platform') }}#crm">CRM</a></div>
            <div><h3>Pipeline report</h3><p>Open and weighted value, forecast by close month, win rate and stalled deals.</p><a class="link-arrow" href="{{ route('site.platform') }}#reports">Reports</a></div>
        </div>
        <p class="fine mt-4">Anything not listed here is on the <a href="{{ route('site.availability') }}">availability page</a>.</p>
    </div>
</section>

<section class="section on-ink">
    <div class="wrap">
        <x-site.section-head title="Honest by design: three labels, every feature" />
        <div class="ledger">
            <div>
                <span class="mark mark-available">Works today</span>
                <ul>
                    <li>Signed intake, duplicate and spam handling</li>
                    <li>Scoring rules with the reasons kept</li>
                    <li>Routing by region, segment and capacity</li>
                    <li>Response clock with escalation</li>
                    <li>Built-in CRM, deals board and pipeline report</li>
                </ul>
            </div>
            <div>
                <span class="mark mark-built">Built, never run live</span>
                <ul>
                    <li>WhatsApp Business and Zoom Phone calls</li>
                    <li>Customer email replies</li>
                    <li>Email and Slack alerts</li>
                    <li>Online payment and AI reading of messages</li>
                </ul>
            </div>
            <div>
                <span class="mark mark-planned">Not yet</span>
                <ul>
                    <li>Forecasting models</li>
                    <li>Visual workflow builder</li>
                    <li>Mailbox sync, custom fields, mobile app</li>
                </ul>
            </div>
        </div>
        <p class="fine mt-4">The full list, with what each label means, is on the <a href="{{ route('site.availability') }}">availability page</a>.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head title="Who it is for" />
        <div class="cap-grid">
            <div><h3>Whoever owns the first reply</h3><p>A clear queue, the reason a lead is theirs and the time left to respond.</p></div>
            <div><h3>The manager who needs proof</h3><p>Response time by source, missed deadlines and what happened next.</p></div>
            <div><h3>The person setting it up</h3><p>Rules and deadlines in forms, tested on a sample lead before they go live.</p><a class="link-arrow" href="{{ route('site.solutions') }}">Solutions</a></div>
        </div>
    </div>
</section>

@include('site.partials.closing')
@endsection
