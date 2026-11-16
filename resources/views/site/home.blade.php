@extends('layouts.site')

@section('head')
<script type="application/ld+json">{!! \App\Site\StructuredData::software() !!}</script>
<script type="application/ld+json">{!! \App\Site\StructuredData::organization() !!}</script>
<link rel="preload" as="image" href="{{ asset('images/product/lead-escalated-2000.webp') }}" imagesrcset="{{ asset('images/product/lead-escalated-1000.webp') }} 1000w, {{ asset('images/product/lead-escalated-2000.webp') }} 2000w" imagesizes="(min-width: 992px) 560px, 100vw">
@endsection

@section('content')
@php($signup = config('routewise.signup_enabled') && ! config('routewise.public_demo'))

{{-- 1. Hero: the problem in the owner's words, and the real clock --}}
<section class="st-hero">
    <div class="wrap">
        <div>
            <p class="label">Lead response software, with a built-in CRM</p>
            <h1>A new enquiry just arrived. <em>Someone has to answer it.</em></h1>
            <p class="lede">Routewise gives every new enquiry an owner and a deadline. If nobody replies in time, it moves to the next person, and the record shows why.</p>
            <div class="st-ctas">
                @if($signup)<a class="btn btn-ink btn-lg" href="{{ route('register') }}">Start free trial</a>@endif
                <a class="btn {{ $signup ? 'btn-line' : 'btn-ink' }} btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a walkthrough</a>
                <a class="link-arrow" href="#one-enquiry">Follow one enquiry</a>
            </div>
            <p class="fine st-micro">14 days free, no card asked. @if(config('routewise.public_demo'))<a href="{{ route('login') }}">Open the live demo</a>.@endif</p>
        </div>
        <figure class="st-crop">
            <x-site.note style="left:2%;top:-2.6rem;max-width:30rem">the clock starts the moment it arrives</x-site.note>
            <div class="st-crop-frame">
                <x-site.shot image="lead-escalated" sizes="(min-width: 992px) 560px, 100vw" :eager="true" alt="The Speed to lead panel of a Routewise lead: Due in 14 minutes, the owner who should make first contact, a note that the lead was escalated, and a Mark contacted button" />
            </div>
            <figcaption>From the app, with demo data.</figcaption>
        </figure>
    </div>
</section>

{{-- 2. The cost of silence --}}
<section class="st-block">
    <div class="wrap">
        <div class="st-head">
            <p class="label">What goes wrong</p>
            <h2>The booking is usually lost while nobody knows whose turn it is.</h2>
            <p>Not because the clinic does not care. Because an enquiry sits in a shared inbox, and everyone assumes someone else has it.</p>
        </div>
        <div class="st-compare">
            <div class="st-thread is-bad">
                <h3>Without a clock</h3>
                <ol>
                    <li><span class="t">10:02</span><div><b>Enquiry arrives</b><span>“Hi, I'd like a dental cleaning this week. Is Thursday free?”</span></div></li>
                    <li><span class="t">10:05</span><div><b>It sits in the shared inbox</b><span>Reception thinks the manager has it. The manager thinks reception has it.</span></div></li>
                    <li><span class="t">12:40</span><div><b>Still nobody</b><span>No one can say who was meant to reply.</span></div></li>
                    <li class="is-lost"><span class="t">14:15</span><div><b>The patient books somewhere else</b><span>You never find out why.</span></div></li>
                </ol>
            </div>
            <div class="st-thread is-good">
                <h3>With Routewise</h3>
                <ol>
                    <li><span class="t">10:02</span><div><b>Enquiry arrives and gets an owner</b><span>Scored, given to Nadia at reception, with a 5-minute deadline.</span></div></li>
                    <li><span class="t">10:07</span><div><b>No reply yet, so it moves</b><span>Imran, the practice manager, gets it with a fresh 5 minutes.</span></div></li>
                    <li class="is-won"><span class="t">10:09</span><div><b>Imran replies and books Thursday</b><span>The 10:07 miss stays on the record.</span></div></li>
                </ol>
            </div>
        </div>
        <p class="fine mt-3">An illustration with a made-up clinic and made-up times, not a customer story.</p>
    </div>
</section>

{{-- 3. One enquiry, start to finish --}}
<section class="st-block st-tint" id="one-enquiry">
    <div class="wrap">
        <div class="st-two">
            <div class="st-text">
                <p class="label">One enquiry, start to finish</p>
                <h2>Every step is written down, with the reason.</h2>
                <p>This is the record Routewise keeps for one lead. Nobody has to remember what happened, and nobody has to guess who dropped it.</p>
                <ul class="st-facts">
                    <li><b>Scored, with the reasons.</b> Plain rules with points that you can change.</li>
                    <li><b>Given to a person.</b> By area, type of work and who has room today.</li>
                    <li><b>A deadline, then a backup.</b> A miss is recorded, not forgotten.</li>
                </ul>
            </div>
            <div>
                <div class="st-record">
                    <div class="st-record-top"><b>Mrs. Rahman · dental cleaning</b><span>Example record, made-up clinic</span></div>
                    <ol>
                        <li class="st-ev"><span class="t">10:02</span><div><b>Enquiry received</b><p>Website form: “Hi, I'd like a dental cleaning this week. Is Thursday free?”</p><span class="why">Signature checked, duplicates linked.</span></div></li>
                        <li class="st-ev"><span class="t">10:02</span><div><b>Scored 82, hot</b>
                            <ul>
                                <li class="pts"><span>Asks for an appointment</span><i>+30</i></li>
                                <li class="pts"><span>Wants it this week</span><i>+25</i></li>
                                <li class="pts"><span>Gave a phone number</span><i>+20</i></li>
                                <li class="pts"><span>Inside the service area</span><i>+7</i></li>
                            </ul>
                            <span class="why">Example points. In the product, every rule is yours to change.</span></div></li>
                        <li class="st-ev"><span class="t">10:03</span><div><b>Given to Nadia, reception</b><p>Reply deadline: 5 minutes.</p><span class="why">Why: she covers this area and has room today.</span></div></li>
                        <li class="st-ev is-miss"><span class="t">10:08</span><div><b>Deadline missed</b><p>No first contact was recorded. Imran and the people you chose are alerted.</p><span class="why">Recorded on the lead.</span></div></li>
                        <li class="st-ev"><span class="t">10:08</span><div><b>Moved to Imran, practice manager</b><p>A fresh 5 minutes starts.</p><span class="why">Why: next best owner with capacity.</span></div></li>
                        <li class="st-ev is-ok"><span class="t">10:09</span><div><b>First reply recorded</b><p>Imran replied. Time to first reply: 7 minutes, late, and the record says so.</p></div></li>
                        <li class="st-ev"><span class="t">10:15</span><div><b>Saved as a contact and a deal</b><p>Once, with no duplicates. Stage: Qualified.</p></div></li>
                    </ol>
                </div>
                <p class="st-eg">Alerts go out by email, and by Slack or WhatsApp where you have connected them.</p>
            </div>
        </div>
    </div>
</section>

{{-- 4. How it decides who gets the lead --}}
<section class="st-block">
    <div class="wrap">
        <div class="st-two is-flip">
            <div class="st-text">
                <p class="label">Who gets it, and why</p>
                <h2>The score is a list of reasons, not a mystery number.</h2>
                <p>Each rule adds or removes points. Hot starts at 70, warm at 35. Change a value, try a made-up lead on the right, and see exactly which rules fired before you save.</p>
                <p><a class="link-arrow" href="{{ route('site.platform') }}#scoring">How scoring works</a></p>
            </div>
            <figure class="st-shot">
                <x-site.note :flip="true" style="left:50%;top:0.5%">points per rule, yours to change</x-site.note>
                <span class="st-img"><x-site.shot image="scoring" sizes="(min-width: 992px) 700px, 100vw" alt="The Routewise scoring rules page: a list of rules with point values and switches, and a panel that scores a sample lead and lists the rules that fired" /></span>
                <figcaption>The scoring rules screen, with demo data.</figcaption>
            </figure>
        </div>
    </div>
</section>

{{-- 5. The deadline and the backup --}}
<section class="st-block st-tint">
    <div class="wrap">
        <div class="st-two">
            <div class="st-text">
                <p class="label">The deadline and the backup</p>
                <h2>If the first person does not answer, the next one is told.</h2>
                <p>You set how long a hot, warm or cold lead may wait, and whether the clock only runs in working hours. When time is up, the lead moves on instead of waiting.</p>
                <ol class="st-chain">
                    <li><span class="t">0:00</span><b>First owner</b><span>Gets the lead and the clock.</span></li>
                    <li><span class="t">Time up</span><b>Next owner</b><span>A fresh window. The miss stays on the record.</span></li>
                    <li><span class="t">Still open</span><b>Flagged</b><span>It stays on the manager's list until someone replies.</span></li>
                </ol>
                <p><a class="link-arrow" href="{{ route('site.platform') }}#routing">How the response clock works</a></p>
            </div>
            <figure class="st-shot">
                <span class="st-img"><x-site.shot image="sla" sizes="(min-width: 992px) 700px, 100vw" alt="The Routewise response settings: first-contact deadlines per tier, a second window after reassignment, business hours, and a plain description of how escalation works" /></span>
                <figcaption>The response settings, with demo data.</figcaption>
            </figure>
        </div>
    </div>
</section>

{{-- 6. The simple CRM --}}
<section class="st-block">
    <div class="wrap">
        <div class="st-head">
            <p class="label">Where it all lands</p>
            <h2>Every enquiry ends up somewhere you can see it.</h2>
            <p>The lead becomes a contact and a deal in a built-in CRM: a board you can edit, with notes, calls, meetings and tasks. It is early, and we say so: no email sync, custom fields or mobile app yet.</p>
        </div>
        <figure class="st-shot">
            <x-site.note :flip="true" style="left:56%;top:0.5%">move a deal with the menu on its card</x-site.note>
            <span class="st-img"><x-site.shot image="deals" sizes="(min-width: 1240px) 1160px, 100vw" alt="The Routewise deals board with columns for New, Qualified, Proposal, Negotiation and Won, each with its deal count, total value and weighted value, and deal cards with a stage menu" /></span>
            <figcaption>The deals board, with demo data.</figcaption>
        </figure>
    </div>
</section>

{{-- 7. What the owner sees --}}
<section class="st-block st-tint">
    <div class="wrap">
        <div class="st-two is-flip">
            <div class="st-text">
                <p class="label">What the owner can see</p>
                <h2>Whether your team is actually following up.</h2>
                <p>How fast leads get a first reply, how many are inside the deadline, what is overdue right now, and which source gets answered quickest. No spreadsheet to build.</p>
                <p><a class="link-arrow" href="{{ route('site.platform') }}#reports">Reports</a></p>
            </div>
            <figure class="st-shot">
                <x-site.note :flip="true" style="left:44%;top:0.5%">how fast people really answered</x-site.note>
                <span class="st-img"><x-site.shot image="dashboard" sizes="(min-width: 992px) 700px, 100vw" alt="The Routewise dashboard: leads received, hot leads, a speed-to-lead panel with median first contact, share within the deadline and overdue leads, lead flow by day and a funnel" /></span>
                <figcaption>The dashboard, with demo data.</figcaption>
            </figure>
        </div>
    </div>
</section>

{{-- 8. For your kind of business --}}
<section class="st-block">
    <div class="wrap">
        <div class="st-head">
            <p class="label">For your kind of business</p>
            <h2>Different work. The same missed reply.</h2>
        </div>
        <ul class="st-trades">
            <li><h3>Clinics</h3><div><q>Can I come in this week?</q><small>Arrives at 9 pm</small></div><p>It gets a person and a deadline. With working hours switched on, the clock starts when the front desk opens.</p></li>
            <li><h3>Home services</h3><div><q>Water is leaking under the sink. Can someone come today?</q><small>Arrives as a form</small></div><p>Words like emergency and today are read as buying intent, so the lead is flagged hot and put on the fast track.</p></li>
            <li><h3>Salons and spas</h3><div><q>Do you have a bridal package for 12 March? How much for four people?</q><small>Arrives from a link in bio</small></div><p>The date and the price question are kept on the record, and the lead goes to whoever has room today.</p></li>
            <li><h3>Property</h3><div><q>Is the two-bedroom on Palm Street still available? I can view it tomorrow.</q><small>Arrives on WhatsApp</small></div><p>It goes to the agent who covers that area, and moves on if nobody replies in time. WhatsApp is built but has not been run live yet.</p></li>
        </ul>
        <p class="fine mt-3">Example messages, made up. More on the <a href="{{ route('site.solutions') }}">solutions page</a>.</p>
    </div>
</section>

{{-- 9. What works today, and the next step --}}
<section class="st-block st-tint">
    <div class="wrap">
        <div class="st-head">
            <p class="label">What works today</p>
            <h2>Three labels, on every feature.</h2>
            <p>If something is not in the first list, do not assume it exists.</p>
        </div>
        <div class="st-status">
            <div>
                <h3><span class="mark mark-available">Works today</span></h3>
                <ul>
                    <li>Signed intake, duplicate and spam handling</li>
                    <li>Scoring rules with the reasons kept</li>
                    <li>Routing by region, segment and capacity</li>
                    <li>Response clock with escalation</li>
                    <li>Built-in CRM, deals board, pipeline report</li>
                </ul>
            </div>
            <div>
                <h3><span class="mark mark-built">Built, never run live</span></h3>
                <ul>
                    <li>WhatsApp Business and Zoom Phone calls</li>
                    <li>Customer email replies</li>
                    <li>Email and Slack alerts</li>
                    <li>Meta and Google lead ads</li>
                    <li>Online payment, AI reading of messages</li>
                </ul>
            </div>
            <div>
                <h3><span class="mark mark-planned">Not yet</span></h3>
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

<section class="st-end">
    <div class="wrap">
        <h2>See a real enquiry go through it.</h2>
        <p>@if($signup)Start a free workspace in a few minutes and load clearly labelled sample leads, or ask for a 15-minute walkthrough with your own kind of enquiry.@else Ask for a 15-minute walkthrough with your own kind of enquiry.@endif</p>
        <div class="st-ctas">
            @if($signup)<a class="btn btn-ink btn-lg" href="{{ route('register') }}">Start free trial</a>@endif
            <a class="btn {{ $signup ? 'btn-line' : 'btn-ink' }} btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a walkthrough</a>
        </div>
    </div>
</section>
@endsection
