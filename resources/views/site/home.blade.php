@extends('layouts.site')

@section('head')
<script type="application/ld+json">{!! \App\Site\StructuredData::software() !!}</script>
<script type="application/ld+json">{!! \App\Site\StructuredData::organization() !!}</script>
<link rel="preload" as="image" href="{{ asset('images/product/lead-escalated-2000.webp') }}" imagesrcset="{{ asset('images/product/lead-escalated-1000.webp') }} 1000w, {{ asset('images/product/lead-escalated-2000.webp') }} 2000w" imagesizes="(min-width: 1180px) 1100px, 100vw">
@endsection

@section('content')
@php($signup = config('routewise.signup_enabled') && ! config('routewise.public_demo'))

{{-- 1. Hero: a short claim, two buttons, then the real product --}}
<section class="hm-hero">
    <div class="wrap">
        <a class="hm-pill" href="{{ route('site.platform') }}#crm"><span class="hm-pill-dot" aria-hidden="true"></span>Lead response software with a built-in CRM <span aria-hidden="true">&rarr;</span></a>
        <h1>Every lead answered by the right person, <em>on the clock.</em></h1>
        <p class="lede">Routewise scores each new lead, routes it to an owner, starts a first-response deadline and saves it into your own CRM inside Routewise. Every decision keeps its reason.</p>
        <div class="hm-ctas">
            @if($signup)<a class="btn btn-ink btn-lg" href="{{ route('register') }}">Start free trial</a>@endif
            <a class="btn {{ $signup ? 'btn-line' : 'btn-ink' }} btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a demo</a>
        </div>
        <p class="fine hm-micro">14 days free, no card asked. @if(config('routewise.public_demo'))<a href="{{ route('login') }}">Open the live demo</a>.@endif</p>

        <div class="hm-shot">
            <x-site.shot image="lead-escalated" sizes="(min-width: 1180px) 1100px, 100vw" :eager="true" alt="The Routewise lead record for a hot lead whose first-response deadline was missed and escalated, showing the contact, a reading of the message and the assigned owner" />
        </div>
        <p class="fine hm-shot-note">A real lead record in the app, with demo data: the deadline, what happened when it was missed, and the owner.</p>
    </div>
</section>

{{-- 2. What works today, as a strip (honest stand-in for a customer-logo row) --}}
<section class="hm-strip" aria-label="What works today">
    <div class="wrap">
        <p class="hm-strip-label">Works today</p>
        <ul>
            <li>Signed lead intake</li>
            <li>Scoring with reasons</li>
            <li>Routing by region and capacity</li>
            <li>Response clock and escalation</li>
            <li>Built-in CRM and deals board</li>
        </ul>
    </div>
</section>

{{-- 3. The problem, in one statement --}}
<section class="hm-statement">
    <div class="wrap">
        <p>Most leads are not lost to a bad product. <span>They are lost to a slow, unmeasured first reply. A form lands in an inbox nobody opens until Monday, the hottest lead goes to whoever saw it first, and nobody can say how long people actually waited.</span></p>
    </div>
</section>

{{-- 4. How it works: tabs --}}
<section class="hm-section">
    <div class="wrap">
        <div class="hm-head">
            <p class="label">How it works</p>
            <h2>One rule in the gap: every lead has an owner and a deadline.</h2>
        </div>

        <div class="hm-tabs" data-tabs>
            <div class="hm-tablist" role="tablist" aria-label="Steps">
                <button type="button" role="tab" id="tab-score" aria-controls="panel-score" aria-selected="true">1 &middot; Score</button>
                <button type="button" role="tab" id="tab-route" aria-controls="panel-route" aria-selected="false" tabindex="-1">2 &middot; Route</button>
                <button type="button" role="tab" id="tab-respond" aria-controls="panel-respond" aria-selected="false" tabindex="-1">3 &middot; Respond</button>
                <button type="button" role="tab" id="tab-record" aria-controls="panel-record" aria-selected="false" tabindex="-1">4 &middot; Record</button>
            </div>

            <div class="hm-panel" role="tabpanel" id="panel-score" aria-labelledby="tab-score">
                <div class="hm-panel-text">
                    <h3>Know which leads matter, and why</h3>
                    <p>Each rule adds or removes points. Change a value and test it on a sample lead before you save.</p>
                    <ul class="hm-points">
                        <li><b>Plain rules, plain numbers.</b> Hot from 70 points, warm from 35. Spam signals override the tier.</li>
                        <li><b>The working shown.</b> Every lead keeps the list of rules that fired, so a person can see why it was ranked where it was.</li>
                    </ul>
                    <p><a class="link-arrow" href="{{ route('site.platform') }}#scoring">How scoring works</a></p>
                </div>
                <div class="hm-panel-shot"><x-site.shot image="scoring" sizes="(min-width: 992px) 640px, 100vw" alt="The Routewise scoring rules page: a list of rules with point values and switches, and a panel that scores a sample lead and lists the rules that fired" /></div>
            </div>

            <div class="hm-panel" role="tabpanel" id="panel-route" aria-labelledby="tab-route">
                <div class="hm-panel-text">
                    <h3>Every lead gets a person, not a shared inbox</h3>
                    <p>An owner is chosen by region, segment and daily capacity. A buying-intent lead gets a short fast-track deadline.</p>
                    <ul class="hm-points">
                        <li><b>Rules you can read.</b> Region, segment and daily capacity, with reassignment when plans change.</li>
                        <li><b>Nobody overloaded.</b> Daily capacity per owner, and optional working hours.</li>
                    </ul>
                    <p><a class="link-arrow" href="{{ route('site.platform') }}#routing">How routing works</a></p>
                </div>
                <div class="hm-panel-shot"><x-site.shot image="leads" sizes="(min-width: 992px) 640px, 100vw" alt="The Routewise lead list with each lead's score and tier, source, owner and status, such as contact due in 3 minutes or missed deadline" /></div>
            </div>

            <div class="hm-panel" role="tabpanel" id="panel-respond" aria-labelledby="tab-respond">
                <div class="hm-panel-text">
                    <h3>Make sure somebody answers</h3>
                    <p>Each lead has a first-contact deadline. When the deadline passes, the lead moves on instead of waiting.</p>
                    <ul class="hm-points">
                        <li><b>Deadlines you set.</b> By tier, with a fast track for buying intent and optional working hours.</li>
                        <li><b>Escalation, recorded.</b> A missed deadline reassigns the lead to the next best owner when one has capacity, and stays on the record even if the reply comes late.</li>
                    </ul>
                    <p><a class="link-arrow" href="{{ route('site.platform') }}#routing">How the response clock works</a></p>
                </div>
                <div class="hm-panel-shot"><x-site.shot image="sla" sizes="(min-width: 992px) 640px, 100vw" alt="The Routewise response SLA settings: first-contact deadlines per tier, a second window after reassignment, business hours, and a plain description of how escalation works" /></div>
            </div>

            <div class="hm-panel" role="tabpanel" id="panel-record" aria-labelledby="tab-record">
                <div class="hm-panel-text">
                    <h3>Keep the record in one place</h3>
                    <p>A lead that passes intake becomes a contact, a company and a deal in your workspace, once, with no duplicates.</p>
                    <ul class="hm-points">
                        <li><b>A pipeline you can edit.</b> Rename stages, set probabilities, add notes, calls, meetings and tasks.</li>
                        <li><b>Early, and plain about it.</b> No email sync, custom fields or mobile app yet. Contacts import and export as CSV.</li>
                    </ul>
                    <p><a class="link-arrow" href="{{ route('site.platform') }}#crm">See the CRM</a></p>
                </div>
                <div class="hm-panel-shot"><x-site.shot image="deals" sizes="(min-width: 992px) 640px, 100vw" alt="The Routewise deals board with columns for New, Qualified, Proposal, Negotiation and Won, each with its deal count, total value and weighted value, and deal cards with a stage menu" /></div>
            </div>
        </div>
    </div>
</section>

{{-- 5. The first minutes: one example as a timeline --}}
<section class="hm-section hm-dark">
    <div class="wrap">
        <div class="hm-head">
            <p class="label">A lead's first minutes</p>
            <h2>What happens between the form and the first reply.</h2>
        </div>
        <ol class="rail">
            <li class="hot"><div class="t">00:00</div><h3>Received</h3><p>A signed request from the website form. The signature and timestamp are checked and duplicates are linked.</p></li>
            <li class="hot"><div class="t">00:01</div><h3>Scored</h3><p>Company email, senior title and buying words add points. The result is a tier, with the reasons attached.</p></li>
            <li><div class="t">00:02</div><h3>Routed</h3><p>An owner is chosen by region, segment and daily capacity. A buying-intent lead gets a five-minute fast-track deadline.</p></li>
            <li class="late"><div class="t">00:07</div><h3>Missed, then escalated</h3><p>No first contact: the lead moves to the next best owner and the record keeps the miss. The people you chose are told by email, and by Slack or WhatsApp where you have connected them.</p></li>
        </ol>
        <p class="fine mt-4">The sequence follows the product's default deadlines; every deadline, rule and working-hours window can be changed.</p>
    </div>
</section>

{{-- 6. Bento: the rest of the product --}}
<section class="hm-section">
    <div class="wrap">
        <div class="hm-head">
            <p class="label">The rest of the product</p>
            <h2>Everything a small team needs after the first reply.</h2>
        </div>
        <div class="hm-bento">
            <article class="hm-card hm-card-wide">
                <div class="hm-card-text"><h3>Pipeline report</h3><p>Open and weighted value, forecast by expected close month, win rate and stalled deals, from your own probabilities.</p><a class="link-arrow" href="{{ route('site.platform') }}#reports">Reports</a></div>
                <div class="hm-card-shot"><x-site.shot image="pipeline-report" sizes="(min-width: 992px) 720px, 100vw" alt="The Routewise pipeline report with open and weighted value, a forecast by close month, win rate and stalled deals" /></div>
            </article>
            <article class="hm-card">
                <div class="hm-card-text"><h3>Response time by source</h3><p>See which sources get answered fast, and which leave people waiting.</p></div>
                <div class="hm-card-shot"><x-site.shot image="source-report" sizes="(min-width: 992px) 380px, 100vw" alt="The Routewise source report: for each lead source, leads received, qualified, hot, saved in the CRM and median time to first contact" /></div>
            </article>
            <article class="hm-card">
                <div class="hm-card-text"><h3>Contacts and companies</h3><p>One record per person, with notes, calls, meetings and tasks. CSV in and out.</p></div>
                <div class="hm-card-shot"><x-site.shot image="contacts" sizes="(min-width: 992px) 380px, 100vw" alt="The Routewise contacts list with each person's company, owner, source and when they were added" /></div>
            </article>
            <article class="hm-card">
                <div class="hm-card-text"><h3>Rule-based automations</h3><p>Simple rules inside the CRM, recorded and loop-safe.</p></div>
                <div class="hm-card-shot"><x-site.shot image="automations" sizes="(min-width: 992px) 380px, 100vw" alt="The Routewise automations page: a rule that creates a task for hot leads, and a list of recent runs with their results" /></div>
            </article>
            <article class="hm-card">
                <div class="hm-card-text"><h3>A view for the manager</h3><p>What is waiting, what was missed and what happened next, on one screen.</p></div>
                <div class="hm-card-shot"><x-site.shot image="dashboard" sizes="(min-width: 992px) 380px, 100vw" alt="The Routewise dashboard: leads received, hot leads, a speed-to-lead panel with median first contact and overdue leads, lead flow by day and a funnel" /></div>
            </article>
        </div>
    </div>
</section>

{{-- 7. Who it is for --}}
<section class="hm-section hm-tint">
    <div class="wrap">
        <div class="hm-head">
            <p class="label">Who it is for</p>
            <h2>Built for businesses where the first reply wins the job.</h2>
        </div>
        <div class="hm-who">
            <a href="{{ route('site.solutions') }}"><b>Clinics</b><span>A consultation request gets an owner and a short deadline, not a place in a shared inbox.</span></a>
            <a href="{{ route('site.solutions') }}"><b>Home services</b><span>An emergency call-out request is read as buying intent, flagged hot and put on the fast track.</span></a>
            <a href="{{ route('site.solutions') }}"><b>Salons and spas</b><span>Booking and price questions are routed to whoever has capacity, and the reply clock starts at once.</span></a>
            <a href="{{ route('site.solutions') }}"><b>Property</b><span>A viewing request goes to the agent for that area, and moves on if nobody replies in time.</span></a>
        </div>
    </div>
</section>

{{-- 8. Honest status --}}
<section class="hm-section hm-dark">
    <div class="wrap">
        <div class="hm-head">
            <p class="label">Honest by design</p>
            <h2>Three labels, on every feature.</h2>
        </div>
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

{{-- 9. Questions --}}
<section class="hm-section">
    <div class="wrap hm-narrow">
        <div class="hm-head">
            <p class="label">Questions</p>
            <h2>Things people ask first.</h2>
        </div>
        <div class="hm-faq">
            <details><summary>Does it replace my CRM?</summary><p>It can be your CRM: contacts, companies, a deals board, tasks and a pipeline report are built in. It is early, so it has no mailbox sync, custom fields or mobile app yet. If you already use another CRM, leads can still be sent there.</p></details>
            <details><summary>What happens when nobody answers in time?</summary><p>The lead moves to the next best owner when one has capacity, a fresh deadline starts, and the miss stays on the record even if the reply comes late. The people you chose are alerted by email, and by Slack or WhatsApp where you have connected them.</p></details>
            <details><summary>Is it AI?</summary><p>Reading a message for intent, urgency and budget is rule-based, and the product says so. An optional AI provider for reading and draft replies is built but has never been run against a live provider. A person always sends.</p></details>
            <details><summary>What can send leads in?</summary><p>Any website form or tool that can send a signed request. Lead ads from Meta and Google are built but have not been run on a live account.</p></details>
            <details><summary>How does the trial work?</summary><p>14 days free, no card asked. Limits are enforced in the product, and after the trial ends the workspace becomes read-only. See <a href="{{ route('site.pricing') }}">pricing</a> for the plan limits.</p></details>
        </div>
    </div>
</section>

@include('site.partials.closing')
@endsection
