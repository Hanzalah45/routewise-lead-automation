@extends('layouts.site')

@section('head')
<script type="application/ld+json">{!! \App\Site\StructuredData::software() !!}</script>
<script type="application/ld+json">{!! \App\Site\StructuredData::organization() !!}</script>
@endsection

@section('content')
@php($signup = config('routewise.signup_enabled') && ! config('routewise.public_demo'))

{{-- 1. Hero: a live enquiry, from arrival to a reply --}}
<section class="pv-hero">
    <div class="pv-wrap">
        <div>
            <h1>Every enquiry gets an owner<br><span>and a deadline</span></h1>
            <p class="lede">If nobody replies in time, it moves to the next person. The reason for every step is kept.</p>
            <div class="pv-ctas">
                @if($signup)<a class="btn btn-ink btn-lg" href="{{ route('register') }}">Start free trial</a>@endif
                <a class="btn {{ $signup ? 'btn-line' : 'btn-ink' }} btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a walkthrough</a>
                @if(file_exists(public_path('videos/portal-tour.mp4')))<button type="button" class="pv-watch" data-video-open><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="11"/><path d="M10 8l6 4-6 4z"/></svg>Watch the portal tour</button>@endif
            </div>
            <p class="fine pv-micro">14 days free, no card needed @if(config('routewise.public_demo'))· <a href="{{ route('login') }}">Open the live demo</a>@endif</p>
        </div>

        <div class="app" data-demo data-step="5" role="img" aria-label="An animated example: a new dental enquiry arrives, is scored, given to the receptionist with a five-minute deadline, and is answered on time.">
            <div class="pv-win">
                <div class="pv-win-bar"><i></i><i></i><i></i><span>HizFlow · Enquiries</span></div>
                <div class="app-body">
                    <div class="d-feed">
                        <div class="d-lead">
                            <div class="d-src">Website form · 10:02</div>
                            <span class="d-name">Sarah Ahmed</span>
                            <span class="d-msg">“Hi, I’d like a dental cleaning this week. Is Thursday free?”</span>
                            <div class="d-chips"><em class="hot">Hot · 82</em><em>Asks for an appointment</em><em>Wants it this week</em><em>Phone number given</em></div>
                            <div class="d-owner"><span class="d-av" data-av>N</span><span><b data-owner>Nadia, reception</b></span></div>
                        </div>
                        <ul class="d-log">
                            <li>10:02 · Received and scored</li>
                            <li>10:03 · Given to Nadia, 5 minutes to reply</li>
                            <li class="is-ok">10:05 · Nadia replied in 2&nbsp;min 48&nbsp;s</li>
                        </ul>
                    </div>
                    <div class="d-side">
                        <div class="d-ring">
                            <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false"><circle class="d-track" cx="60" cy="60" r="52" fill="none" stroke-width="6"/><circle class="d-arc" data-arc cx="60" cy="60" r="52" fill="none" stroke-width="6" stroke-linecap="round" transform="rotate(-90 60 60)" stroke-dasharray="326.7" stroke-dashoffset="0"/></svg>
                            <div class="d-time" data-time>02:48<small>to reply</small></div>
                        </div>
                        <div class="d-state" data-state>Answered on time</div>
                    </div>
                </div>
            </div>
            <div class="d-phone"><b>New enquiry for you</b><span class="d-av">N</span><span>Sarah Ahmed · dental cleaning · reply within 5 minutes</span></div>
        </div>
    </div>
</section>

{{-- Customers (real logos only; empty until a customer agrees) --}}
{{-- Design preview: on a local machine only, open /?preview=1 to see where logos and quotes will go. Never shown in any other environment. --}}
@php($preview = app()->environment('local') && request()->boolean('preview'))
@php($logos = collect(config('site.customer_logos')))
@if($preview && $logos->isEmpty())
<div class="pv-wrap"><div class="pv-logos is-sample" aria-label="Design preview of the customer logo strip"><p>Used by</p><ul>@foreach(range(1, 5) as $i)<li><span class="pv-sample-logo">Your logo here</span></li>@endforeach</ul></div></div>
@endif
@if($logos->isNotEmpty())
<div class="pv-wrap"><div class="pv-logos" aria-label="Customers"><p>Used by</p><ul>@foreach($logos as $l)<li>@if(!empty($l['url']))<a href="{{ $l['url'] }}" rel="noopener"><img src="{{ asset($l['logo']) }}" alt="{{ $l['name'] }}" height="32"></a>@else<img src="{{ asset($l['logo']) }}" alt="{{ $l['name'] }}" height="32">@endif</li>@endforeach</ul></div></div>
@endif

{{-- Where enquiries come from --}}
<div class="pv-wrap">
    <div class="pv-sources" aria-label="Where enquiries come from">
        <p>Enquiries arrive from</p>
        <ul>
            <li>Website forms</li>
            <li>Meta lead ads</li>
            <li>Google lead ads</li>
            <li>WhatsApp</li>
            <li>Any tool that can send a secure web request</li>
        </ul>
    </div>
</div>

<div class="pv-wrap">

{{-- 2. The problem --}}
<section class="pv-panel pv-dark pv-reveal">
    <div class="pv-split">
        <div>
            <p class="pv-kicker">The problem</p>
            <h2 class="pv-h2">A missed enquiry is a missed booking <span>and nobody knows it happened</span></h2>
            <p class="pv-sub">Messages land in a shared inbox, a spreadsheet or a phone. Everyone assumes someone else has it. By the time anyone looks, the customer may have booked somewhere else.</p>
        </div>
        <div class="pv-inbox" aria-label="An example inbox where nobody has replied">
            <div class="pv-mail"><span class="d-av">S</span><div><b>Sarah Ahmed</b><span>Dental cleaning this week? Is Thursday free?</span></div><div class="age"><span>2&nbsp;h 15&nbsp;min</span><small>no reply</small></div></div>
            <div class="pv-mail"><span class="d-av">T</span><div><b>Tom Becker</b><span>Water leaking under the sink, can someone come today?</span></div><div class="age"><span>1&nbsp;h 5&nbsp;min</span><small>no reply</small></div></div>
            <div class="pv-mail"><span class="d-av">L</span><div><b>Layla Aziz</b><span>Bridal package for 12 March, how much for four?</span></div><div class="age"><span>22&nbsp;min</span><small>no reply</small></div></div>
            <div class="pv-mail"><span class="d-av">O</span><div><b>Omar Said</b><span>Is the two-bedroom on Palm Street still available?</span></div><div class="age"><span>11&nbsp;min</span><small>no reply</small></div></div>
        </div>
    </div>
</section>

{{-- 2b. What published research says (one real study, with its limits) --}}
<section class="pv-evidence pv-reveal" aria-label="What research says about reply speed">
    <figure>
        <p class="pv-fig">Nearly 7×</p>
        <figcaption>as likely to have a real conversation with a decision maker when a company replies to an online enquiry within an hour, compared with one that waits an hour longer.</figcaption>
    </figure>
    <figure>
        <p class="pv-fig">23%</p>
        <figcaption>of the 2,241 US companies audited never replied to a test enquiry. Those that did reply took 42 hours on average.</figcaption>
    </figure>
    <p class="pv-cite">Source: James Oldroyd, Kristina McElheran and David Elkington, <a href="https://hbr.org/2011/03/the-short-life-of-online-sales-leads" rel="noopener">“The Short Life of Online Sales Leads”</a>, Harvard Business Review, March 2011. It studied online sales enquiries at US companies, not clinics, and measured conversations, not sales.</p>
</section>

{{-- 3. An owner for every enquiry --}}
<section class="pv-panel pv-sand pv-reveal">
    <div class="pv-split is-flip">
        <div class="pv-assign" aria-label="Four enquiries, each given to a person with the reason">
            <div class="pv-job"><div><b>Sarah Ahmed · dental cleaning</b><span>Website form</span><br><span class="rule">Because Nadia covers this area and has room today</span></div><span class="pv-who"><span class="d-av">N</span>Nadia</span></div>
            <div class="pv-job"><div><b>Tom Becker · leaking sink</b><span>Website form</span><br><span class="rule">Because Jo is on call for emergencies</span></div><span class="pv-who"><span class="d-av b">J</span>Jo</span></div>
            <div class="pv-job"><div><b>Layla Aziz · bridal package</b><span>Link in bio</span><br><span class="rule">Because Mira has the fewest open enquiries today</span></div><span class="pv-who"><span class="d-av">M</span>Mira</span></div>
            <div class="pv-job"><div><b>Omar Said · two-bedroom viewing</b><span>WhatsApp</span><br><span class="rule">Because Hana is the agent for Palm Street</span></div><span class="pv-who"><span class="d-av b">H</span>Hana</span></div>
        </div>
        <div>
            <p class="pv-kicker">Every enquiry gets an owner</p>
            <h2 class="pv-h2">The moment it arrives, <span>someone is responsible</span></h2>
            <p class="pv-sub">HizFlow reads the message and scores it. Then it picks a person by area, work type and who has room today. The reason is saved with it.</p>
            <ul class="pv-points">
                <li>Scoring rules you can read and change</li>
                <li>Routing by region, segment and daily capacity</li>
                <li>Website forms, Meta and Google lead ads, WhatsApp</li>
            </ul>
            <a class="pv-link" href="{{ route('site.platform') }}#scoring">How scoring and routing work</a>
        </div>
    </div>
</section>

{{-- 4. The response clock --}}
<section class="pv-panel pv-sage pv-reveal">
    <div class="pv-split">
        <div>
            <p class="pv-kicker">The response clock</p>
            <h2 class="pv-h2">A deadline starts <span>and if it passes, the next person is told</span></h2>
            <p class="pv-sub">You set how long a hot, warm or cold enquiry may wait. Working hours are optional. A miss moves the enquiry on and alerts your managers. It stays on the record.</p>
            <a class="pv-link" href="{{ route('site.platform') }}#routing">How the response clock works</a>
        </div>
        <div class="pv-clock">
            <div class="pv-bigring">
                <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false"><circle class="track" cx="60" cy="60" r="52" fill="none" stroke-width="5"/><circle class="arc" cx="60" cy="60" r="52" fill="none" stroke-width="5" stroke-linecap="round" transform="rotate(-90 60 60)"/></svg>
                <div class="t">05:00<small>to first reply</small></div>
            </div>
            <ol class="pv-path">
                <li><span class="tt">0:00</span><b>Nadia gets it</b>The enquiry, the reason, and a 5-minute clock</li>
                <li class="late"><span class="tt">5:00</span><b>Time is up</b>The miss is recorded on the enquiry and the managers you chose are alerted</li>
                <li><span class="tt">5:00</span><b>Imran gets it</b>A fresh deadline starts and the first miss stays on the record</li>
            </ol>
        </div>
    </div>
</section>

{{-- 4b. The portal tour: 13 tools in 6 jobs, each one a jump point in the video --}}
<section class="pv-panel pv-white pv-reveal" id="tour">
    <p class="pv-kicker">The portal tour</p>
    <h2 class="pv-h2" style="max-width:22ch">13 tools, six jobs, <span>one screen at a time</span></h2>
    <p class="pv-sub">Watch the real portal in under two minutes. Or jump straight to the part you care about.</p>
    <div class="pv-tour" data-tour style="margin-top:clamp(2rem,4vw,3rem)">
        <ol class="pv-jobs">
            <li><button type="button" data-seek="4"><span class="n">1</span><span class="t"><b>Capture</b><em>Forms, lead ads and WhatsApp land in one list. Duplicates are linked and spam is flagged.</em><i>Enquiry sources</i></span><span class="at">0:04</span></button></li>
            <li><button type="button" data-seek="12"><span class="n">2</span><span class="t"><b>Understand</b><em>Each enquiry is scored on rules you set, and the message is read for what the customer wants.</em><i>Scoring rules</i><i>Message reading</i></span><span class="at">0:12</span></button></li>
            <li><button type="button" data-seek="27"><span class="n">3</span><span class="t"><b>Assign and time</b><em>Each one gets an owner and a reply deadline. If nobody answers, the next person is told.</em><i>Routing</i><i>Response clock</i></span><span class="at">0:27</span></button></li>
            <li><button type="button" data-seek="43"><span class="n">4</span><span class="t"><b>Talk and book</b><em>Email and WhatsApp threads, drafted replies, reminders, meetings and calls sit on the enquiry.</em><i>Inbox and replies</i><i>Follow-ups and meetings</i><i>Calls</i></span><span class="at">0:43</span></button></li>
            <li><button type="button" data-seek="50"><span class="n">5</span><span class="t"><b>Track</b><em>Contacts, companies, a deals board, reports and simple rules for the routine.</em><i>Contacts and deals</i><i>Pipeline report</i><i>Automations</i></span><span class="at">0:50</span></button></li>
            <li><button type="button" data-seek="89"><span class="n">6</span><span class="t"><b>Team and privacy</b><em>Five roles decide who sees what. Every change is logged.</em><i>Roles and audit log</i><i>Privacy tools</i></span><span class="at">1:29</span></button></li>
        </ol>
        <div class="pv-player">
            @if(file_exists(public_path('videos/portal-tour.mp4')))
            <video controls playsinline preload="none"@if(file_exists(public_path('videos/portal-tour.jpg'))) poster="{{ asset('videos/portal-tour.jpg') }}"@endif><source src="{{ asset('videos/portal-tour.mp4') }}" type="video/mp4"></video>
            @endif
        </div>
    </div>
</section>

{{-- 5. One complete history --}}
<section class="pv-panel pv-white pv-reveal">
    <div class="pv-stackhead">
        <div>
            <p class="pv-kicker">One complete history</p>
            <h2 class="pv-h2" style="max-width:22ch">Who it came from, what they asked, <span>and what happened next</span></h2>
        </div>
        <div>
            <p class="pv-sub" style="margin-top:0">Each enquiry becomes one contact and one deal. Notes, calls, meetings and tasks live with it. Nothing is copied between sheets.</p>
            <a class="pv-link" href="{{ route('site.platform') }}#crm">See the CRM</a>
        </div>
    </div>
    <div class="pv-stage pv-bigwin">
        <div class="pv-win"><div class="pv-win-bar"><i></i><i></i><i></i><span>HizFlow · Enquiry</span></div><x-site.shot image="lead-escalated" sizes="(min-width: 1240px) 1100px, 100vw" alt="A HizFlow lead record: the contact, the message, a reading of what the customer wants, the Speed to lead panel with a deadline, and the owner" /></div>
        <div class="pv-float is-hot" style="inset-inline-start:-5.2rem;top:14%"><small>Score</small><b>Hot · 75</b></div>
        <div class="pv-float" style="inset-inline-start:2rem;bottom:-1.4rem"><small>Reason</small><b style="font-size:0.98rem">Asks for pricing and a demo today</b></div>
        <div class="pv-float" style="inset-inline-end:2rem;top:-1.4rem"><small>Owner and deadline</small><b style="font-size:0.98rem">Sam Ortega · due in 14&nbsp;min</b></div>
    </div>
</section>

{{-- 6. The owner’s view --}}
<section class="pv-panel pv-dark pv-reveal">
    <div class="pv-split">
        <div>
            <p class="pv-kicker">The owner’s view</p>
            <h2 class="pv-h2">See whether your team <span>is actually following up</span></h2>
            <p class="pv-sub">See how fast enquiries get a first reply. See what is overdue right now. See which source gets answered quickest.</p>
            <a class="pv-link" href="{{ route('site.platform') }}#reports">Reports</a>
        </div>
        <div class="pv-stage">
            <div class="pv-win"><div class="pv-win-bar"><i></i><i></i><i></i><span>HizFlow · Dashboard</span></div><x-site.shot image="dashboard" sizes="(min-width: 992px) 700px, 100vw" alt="The HizFlow dashboard: leads received, hot leads, a speed-to-lead panel with median first contact, share within the deadline and overdue leads, lead flow by day and a funnel" /></div>
            <div class="pv-float is-ok" style="inset-inline-start:2rem;bottom:-1.4rem"><small>Within the deadline · example</small><b><span data-count="76">76</span>%</b></div>
            <div class="pv-float" style="inset-inline-end:2rem;top:-1.4rem"><small>Median first contact · example</small><b><span data-count="17">17</span>&nbsp;min</b></div>
        </div>
    </div>
</section>

{{-- 7. The board --}}
<section class="pv-panel pv-sand pv-reveal">
    <div class="pv-stackhead">
        <div>
            <p class="pv-kicker">The pipeline</p>
            <h2 class="pv-h2" style="max-width:20ch">From enquiry to booked, <span>on one board</span></h2>
        </div>
        <div>
            <p class="pv-sub" style="margin-top:0">Every enquiry lands here as a deal that already has its owner. Move it with the menu on its card. Rename the stages and set the win chance for each. See open and weighted value for each stage.</p>
        </div>
    </div>
    <div class="pv-bigwin"><div class="pv-win"><div class="pv-win-bar"><i></i><i></i><i></i><span>HizFlow · Deals</span></div><x-site.shot image="deals" sizes="(min-width: 1240px) 1100px, 100vw" alt="The HizFlow deals board with columns for New, Qualified, Proposal, Negotiation and Won, each with its deal count, total value and weighted value, and deal cards with a stage menu" /></div></div>
</section>

{{-- 8. For your kind of business --}}
<section class="pv-panel pv-white pv-reveal">
    <p class="pv-kicker">For your kind of business</p>
    <h2 class="pv-h2" style="max-width:22ch">Different work, <span>the same enquiry that must not wait</span></h2>
    <div class="pv-trades" data-trades style="margin-top:clamp(2rem,4vw,3rem)">
        <div class="pv-tabs" role="tablist" aria-label="Kind of business">
            <button type="button" role="tab" id="t-clinic" aria-controls="p-clinic" aria-selected="true"><svg class="ti" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg><span>Clinics<small>Appointment requests</small></span></button>
            <button type="button" role="tab" id="t-home" aria-controls="p-home" aria-selected="false" tabindex="-1"><svg class="ti" viewBox="0 0 24 24" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.5-.7-.7-2.5z"/></svg><span>Home services<small>Call-outs and quotes</small></span></button>
            <button type="button" role="tab" id="t-salon" aria-controls="p-salon" aria-selected="false" tabindex="-1"><svg class="ti" viewBox="0 0 24 24" aria-hidden="true"><circle cx="6" cy="6" r="2.5"/><circle cx="6" cy="18" r="2.5"/><path d="M8 7.5L20 18M8 16.5L20 6"/></svg><span>Salons and spas<small>Bookings and packages</small></span></button>
            <button type="button" role="tab" id="t-property" aria-controls="p-property" aria-selected="false" tabindex="-1"><svg class="ti" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11l9-7 9 7M5 10v10h14V10M10 20v-6h4v6"/></svg><span>Property<small>Viewings and enquiries</small></span></button>
        </div>
        <div>
            <div class="pv-case" role="tabpanel" id="p-clinic" aria-labelledby="t-clinic"><div class="d-src">Arrives at 9 pm, website form</div><q>Hi, I’d like a dental cleaning this week. Is Thursday free?</q><dl><dt>Scored</dt><dd>Hot: asks for an appointment, wants it this week</dd><dt>Given to</dt><dd>Reception, with a 5-minute deadline that starts when the front desk opens</dd><dt>If no reply</dt><dd>Moves to the practice manager and stays on the record</dd></dl><a class="pv-link" href="{{ route('site.solutions') }}">See the clinic setup</a></div>
            <div class="pv-case" role="tabpanel" id="p-home" aria-labelledby="t-home"><div class="d-src">Arrives mid-morning, website form</div><q>Water is leaking under the kitchen sink. Can someone come today?</q><dl><dt>Scored</dt><dd>Hot: emergency and today are read as buying intent</dd><dt>Given to</dt><dd>Whoever covers the area and has room, on the fast track</dd><dt>If no reply</dt><dd>Moves to the next owner and the managers you chose are alerted</dd></dl><a class="pv-link" href="{{ route('site.solutions') }}">See the home services setup</a></div>
            <div class="pv-case" role="tabpanel" id="p-salon" aria-labelledby="t-salon"><div class="d-src">Arrives from a link in bio</div><q>Do you have a bridal package for 12 March? How much for four people?</q><dl><dt>Scored</dt><dd>Warm to hot: a date and a price question</dd><dt>Given to</dt><dd>Reception, by who has the fewest open enquiries today</dd><dt>If no reply</dt><dd>Moves to the salon manager before the customer asks elsewhere</dd></dl><a class="pv-link" href="{{ route('site.solutions') }}">See the salon setup</a></div>
            <div class="pv-case" role="tabpanel" id="p-property" aria-labelledby="t-property"><div class="d-src">Arrives on WhatsApp</div><q>Is the two-bedroom on Palm Street still available? I can view it tomorrow.</q><dl><dt>Scored</dt><dd>Hot: availability asked, a viewing offered</dd><dt>Given to</dt><dd>The agent who covers that area</dd><dt>If no reply</dt><dd>Moves to the team enquiry with a fresh deadline</dd></dl><a class="pv-link" href="{{ route('site.solutions') }}">See the property setup</a></div>
        </div>
    </div>
</section>

{{-- 8b. Team and privacy --}}
<section class="pv-panel pv-sage pv-reveal">
    <div class="pv-split">
        <div>
            <p class="pv-kicker">Team and privacy</p>
            <h2 class="pv-h2">Who sees what stays in your hands <span>and every change is logged</span></h2>
            <p class="pv-sub">Give each person the right role. Keep consent on the record. Export or erase a person’s data when asked.</p>
        </div>
        <div class="pv-controls">
            <div class="pv-roles"><span class="is-on">Owner</span><span>Admin</span><span>Manager</span><span>Member</span><span>Viewer</span></div>
            <ul class="pv-audit">
                <li><time>10:11</time> Nadia changed Imran’s role to Manager</li>
                <li><time>10:14</time> Imran exported 12 contacts</li>
                <li><time>10:20</time> Consent withdrawn, reminders stopped</li>
            </ul>
            <div class="pv-acts"><span class="is-ok">Consent given</span><span>Export</span><span>Erase</span></div>
        </div>
    </div>
</section>

{{-- 8c. Customers in their words: shown only when there are real, approved quotes --}}
@php($quotes = collect(config('site.testimonials'))->where('approved', true)->values())
@if($preview && $quotes->isEmpty())
<section class="pv-panel pv-sand" id="customers-preview">
    <p class="pv-kicker">In their words</p>
    <h2 class="pv-h2" style="max-width:20ch">What customers say <span>about answering faster</span></h2>
    <p class="pv-sample-note">Design preview only. These are not real customers and this never shows outside a local machine.</p>
    <div class="pv-quotes">
        @foreach(range(1, 3) as $i)
        <figure class="pv-quote"><blockquote>“A real customer’s own words will go here, in two or three sentences.”</blockquote><figcaption><b>Customer name</b>Role, Business name</figcaption></figure>
        @endforeach
    </div>
</section>
@endif
@if($quotes->isNotEmpty())
<section class="pv-panel pv-sand pv-reveal" id="customers">
    <p class="pv-kicker">In their words</p>
    <h2 class="pv-h2" style="max-width:20ch">What customers say <span>about answering faster</span></h2>
    <div class="pv-quotes">
        @foreach($quotes as $q)
        <figure class="pv-quote"><blockquote>“{{ $q['quote'] }}”</blockquote><figcaption><b>{{ $q['name'] }}</b>{{ $q['role'] }}, {{ $q['business'] }}</figcaption></figure>
        @endforeach
    </div>
</section>
@endif

{{-- 8d. Pricing --}}
@php($pilot = config('site.pilot'))
<section class="pv-panel pv-white pv-reveal" id="pricing">
    <p class="pv-kicker">Pricing</p>
    <h2 class="pv-h2" style="max-width:20ch">Try it free, <span>then start as a founding pilot</span></h2>
    <div class="pv-plans">
        <div class="pv-plan">
            <h3>Free trial</h3>
            <div class="pv-price">Free<span> for 14 days</span></div>
            <ul>
                <li>No card needed</li>
                <li>Every tool in the portal tour</li>
                <li>Your workspace becomes read-only afterwards, and nothing is deleted</li>
            </ul>
            @if($signup)<a class="btn btn-ink btn-lg" href="{{ route('register') }}">Start free trial</a>@else<a class="btn btn-ink btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a walkthrough</a>@endif
        </div>
        @if($pilot['enabled'])
        <div class="pv-plan is-featured">
            <h3>{{ $pilot['name'] }}</h3>
            <div class="pv-price">{{ $pilot['price'] }}<span> for {{ $pilot['term'] }}</span></div>
            <ul>
                <li>{{ $pilot['users'] }} on the workspace</li>
                @foreach($pilot['points'] as $point)<li>{{ $point }}</li>@endforeach
            </ul>
            <a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'paid_plans']) }}">Ask for a pilot place</a>
        </div>
        @endif
    </div>
    <p class="fine" style="margin-top:1.5rem">Full details on the <a href="{{ route('site.pricing') }}">pricing page</a>.</p>
</section>

{{-- Founder note: appears only after the owner has approved the text (and a real photo, if one is set) --}}
@php($founder = config('site.founder'))
@if(($founder['approved'] ?? false) && ! empty($founder['note']))
<section class="pv-panel pv-sand pv-reveal" id="founder">
    <div class="pv-founder">
        @if(! empty($founder['photo']))<img class="pv-founder-photo" src="{{ asset($founder['photo']) }}" srcset="{{ asset(str_replace('.jpg', '-224.jpg', $founder['photo'])) }} 224w, {{ asset($founder['photo']) }} 400w" sizes="112px" width="112" height="112" loading="lazy" alt="{{ $founder['name'] }}, {{ $founder['role'] }}">@endif
        <div>
            <p class="pv-kicker">From the team</p>
            <h2 class="pv-h2" style="max-width:24ch">{{ $founder['title'] }}</h2>
            @foreach($founder['note'] as $paragraph)<p class="pv-sub">{{ $paragraph }}</p>@endforeach
            <p class="pv-founder-sign"><b>{{ $founder['name'] }}</b>{{ $founder['role'] }}</p>
        </div>
    </div>
</section>
@endif

{{-- 9. Questions --}}
<section class="pv-panel pv-white pv-reveal">
    <p class="pv-kicker">Questions</p>
    <h2 class="pv-h2" style="max-width:20ch">What people ask <span>before they start</span></h2>
    <div class="pv-faq" style="margin-top:clamp(1.5rem,3vw,2.5rem)">
        <details><summary>Does it replace my CRM?</summary><p>It can. Every enquiry becomes a contact and a deal in the built-in CRM, with notes, calls, meetings, tasks and a pipeline report. If you already use another CRM, enquiries can still be sent to it.</p></details>
        <details><summary>What happens when nobody answers in time?</summary><p>The enquiry moves to the next best owner who has room, a fresh deadline starts, and the miss stays on the record. The people you chose are alerted by email, and by Slack or WhatsApp where you have connected them.</p></details>
        <details><summary>Where can enquiries come from?</summary><p>Your website forms and any tool that can send a secure web request, Meta and Google lead ads, and WhatsApp. Duplicates are linked and spam is flagged.</p></details>
        <details><summary>Who decides how long a reply may take?</summary><p>You do. Set a deadline for hot, warm and cold enquiries, choose working hours, and decide who is alerted when one is missed.</p></details>
        <details><summary>How does the free trial work?</summary><p>Fourteen days, no card needed. See the <a href="{{ route('site.pricing') }}">pricing page</a> for the details.</p></details>
    </div>
</section>

{{-- 10. Closing --}}
<section class="pv-panel pv-dark pv-end pv-reveal">
    <svg class="pv-motif" viewBox="0 0 400 400" aria-hidden="true" focusable="false"><circle cx="200" cy="200" r="60"/><circle cx="200" cy="200" r="110"/><circle cx="200" cy="200" r="160"/><circle cx="200" cy="200" r="195"/><path class="trace" d="M200 200 L310 90"/><circle class="dot" cx="310" cy="90" r="6"/></svg>
    <h2>See your own enquiries on the clock</h2>
    <p>@if($signup)Start a free workspace in minutes, or ask for a 15-minute walkthrough using your kind of enquiry.@else Ask for a 15-minute walkthrough using your kind of enquiry.@endif</p>
    <div class="pv-ctas">
        @if($signup)<a class="btn btn-ink btn-lg" href="{{ route('register') }}">Start free trial</a>@endif
        <a class="btn {{ $signup ? 'btn-line' : 'btn-ink' }} btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a walkthrough</a>
    </div>
</section>

</div>

@if(file_exists(public_path('videos/portal-tour.mp4')))
<dialog class="pv-dialog" data-video aria-label="HizFlow portal tour video">
    <form method="dialog"><button class="pv-dialog-close" aria-label="Close video">&times;</button></form>
    <video controls playsinline preload="none"@if(file_exists(public_path('videos/portal-tour.jpg'))) poster="{{ asset('videos/portal-tour.jpg') }}"@endif><source src="{{ asset('videos/portal-tour.mp4') }}" type="video/mp4"></video>
</dialog>
@endif
@endsection
