@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">Solutions</p>
        <h1>Four situations where the first reply <em>decides the deal.</em></h1>
        <p class="lede">These are scenarios Routewise is designed for, written from how the product works. They are not customer stories. We have no customers to quote yet and will not invent any.</p>
    </div>
</section>

<section class="section" id="agencies" style="scroll-margin-top:5rem">
    <div class="wrap">
        <x-site.section-head no="01" title="Agencies running leads for several clients" />
        <div class="split">
            <div class="stack-lg">
                <p class="statement">One workspace <em>per client</em>, so nothing mixes.</p>
                <p>Rules, owners, sources and reports belong to a workspace. Create one for each client, invite the client as a viewer if they want to watch response times.</p>
            </div>
            <ul class="ruled">
                <li><span>The problem</span><p>Leads from many forms and many clients arrive in one place, with one set of rules.</p></li>
                <li><span>In Routewise</span><p>Separate workspaces with separate secrets. Switch between them from the account menu.</p></li>
                <li><span>Roles</span><p>Viewer is read-only, so a client can watch without changing anything.</p></li>
                <li><span>Limit today</span><p>A person can own up to five workspaces. There is no consolidated multi-client report yet.</p></li>
            </ul>
        </div>
    </div>
</section>

<section class="section on-paper-2 rule-top" id="real-estate" style="scroll-margin-top:5rem">
    <div class="wrap">
        <x-site.section-head no="02" title="Real estate and local services" />
        <div class="split flip">
            <pre class="spec"><span class="c"># routing, in words the team can read</span>
lead from  <span class="k">US</span>, segment <span class="k">residential</span>
  &rarr; owner who covers US
  &rarr; with capacity left today
  &rarr; else the next best owner

<span class="c"># a buying-intent lead</span>
deadline   <span class="k">5 min</span> (fast track)
missed     reassign, alert the manager</pre>
            <div class="stack-lg">
                <p class="statement">Route by <em>region and capacity</em> before another agency answers.</p>
                <p>Enquiries arrive by area and type. Owners declare the regions and segments they cover and how many leads a day they can take. The next best owner is picked automatically when a deadline is missed.</p>
                <p class="fine">The block shows the idea in plain text. In the product you set this in the Owners and Response SLA screens.</p>
            </div>
        </div>
    </div>
</section>

<section class="section" id="software-sales" style="scroll-margin-top:5rem">
    <div class="wrap">
        <x-site.section-head no="03" title="Software sales teams" />
        <div class="split">
            <div class="stack-lg">
                <p class="statement">Tell a buyer from a student, <em>then time the reply.</em></p>
                <p>Demo requests mix with students, competitors and spam. Scoring rules reward a decision-maker title, a company domain and buying words, and subtract points for personal or disposable addresses. The simulator lets a rep check a rule against a made-up lead before it goes live.</p>
            </div>
            <x-site.plate image="leads" sizes="(min-width: 992px) 58vw, 100vw" alt="The Routewise lead list with tier, status, owner and first-response deadline for each lead">
                <b>Fig.</b> The lead list: tier, owner and deadline in one row (demo data).
            </x-site.plate>
        </div>
    </div>
</section>

<section class="section on-ink" id="revenue-leaders" style="scroll-margin-top:5rem">
    <div class="wrap">
        <x-site.section-head no="04" title="Revenue leaders" />
        <div class="split flip">
            <x-site.plate image="source-report" :height="622" sizes="(min-width: 992px) 58vw, 100vw" alt="The Routewise source report comparing lead sources by volume, quality and how quickly their leads get a first response">
                <b>Fig.</b> Source report: which sources are answered fast, and which are not (demo data).
            </x-site.plate>
            <div class="stack-lg">
                <p class="statement" style="color:#fff">See where leads <em>wait</em>, by source.</p>
                <p>The source report compares sources by volume, quality and time to first contact. A source that is always answered slowly usually points at routing, not at people.</p>
                <p class="fine">The pipeline report shows open and weighted value, win rate and stalled deals. It is a way to read the pipeline, not a forecast model; see the <a href="{{ route('site.platform') }}#not-yet" style="color:#fff">Platform page</a> for what is planned.</p>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="05" title="Is it a fit?" />
        <div class="row g-5">
            <div class="col-md-6"><h3>A good fit if</h3><ul class="ruled mt-3"><li><span>Intake</span><p>Leads arrive from web forms or tools that can send a webhook.</p></li><li><span>CRM</span><p>You are happy to keep your leads, contacts and deals in Routewise's own CRM.</p></li><li><span>Goal</span><p>You want response time measured and visible.</p></li></ul></div>
            <div class="col-md-6"><h3>Not yet a fit if</h3><ul class="ruled mt-3"><li><span>CRM</span><p>You need a mature CRM with email sync, custom fields or a mobile app. The built-in one is early.</p></li><li><span>Plan</span><p>You need a paid plan today. Billing is not open.</p></li><li><span>Live proof</span><p>You need WhatsApp proven in production. That adapter is built and tested with faked responses only.</p></li></ul></div>
        </div>
    </div>
</section>

@include('site.partials.closing')
@endsection
