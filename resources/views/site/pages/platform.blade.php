@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">Platform</p>
        <h1>One path for every lead, <em>with the working shown.</em></h1>
        <p class="lede">Routewise sits between where leads come from and where your team works. This page shows each stage on the real product, then lists, separately, what does not exist yet.</p>
    </div>
</section>

<div class="section">
    <div class="wrap">
        <div class="row g-5">
            <aside class="col-lg-3">
                <nav aria-label="On this page">
                    <ul class="index-nav">
                        <li><a href="#intake"><span>Intake</span><span class="mono">01</span></a></li>
                        <li><a href="#scoring"><span>Scoring</span><span class="mono">02</span></a></li>
                        <li><a href="#routing"><span>Routing and the clock</span><span class="mono">03</span></a></li>
                        <li><a href="#visibility"><span>Visibility</span><span class="mono">04</span></a></li>
                        <li><a href="#teams"><span>Teams and workspaces</span><span class="mono">05</span></a></li>
                        <li><a href="#not-yet"><span>Not built yet</span><span class="mono">06</span></a></li>
                    </ul>
                </nav>
            </aside>

            <div class="col-lg-9">
                <div class="stack-lg" style="--gap: 5rem">
                    <section id="intake" style="scroll-margin-top:6rem">
                        <p class="label">01 · Intake <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">Only your own forms can create leads.</h2>
                        <p class="lede mt-3">Each source has its own endpoint and secret. A request must carry a signature over its body and a fresh timestamp, so a leaked address cannot be used to plant or replay leads.</p>
                        <pre class="spec mt-4"><span class="c"># every request</span>
POST  /api/v1/webhooks/<span class="k">{source}</span>
X-Routewise-Signature: t=<span class="k">&lt;unix seconds&gt;</span>,v1=<span class="k">&lt;hex&gt;</span>

v1 = HMAC-SHA256( <span class="k">secret</span>, "&lt;t&gt;.&lt;raw body&gt;" )
<span class="c"># rejected when the timestamp is more than 300 s from server time</span></pre>
                        <p class="mt-4">Repeats are recognised by an external id and answered "already received". The same person arriving twice is linked, not doubled, and throwaway domains and spam phrases are held for review.</p>
                    </section>

                    <section id="scoring" style="scroll-margin-top:6rem">
                        <p class="label">02 · Scoring <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">A score a salesperson can argue with.</h2>
                        <div class="mt-4">
                            <x-site.plate image="scoring" sizes="(min-width: 992px) 50vw, 100vw" :pins="[[55, 36.6], [74, 72.2], [95.6, 83.7]]" alt="The Routewise scoring rules page with point values, switches and a simulator that lists the rules that fired for a sample lead">
                                <b>Fig. 1</b> Scoring rules and the simulator (demo data).
                            </x-site.plate>
                        </div>
                        <ol class="legend mt-5">
                            <li><span><b>Rules with points</b>Company email, senior title, named company, valid phone, buying words and priority markets add points. Personal and disposable emails subtract them.</span></li>
                            <li><span><b>A tier with thresholds</b>Hot from 70, warm from 35. Spam signals override the tier.</span></li>
                            <li><span><b>The breakdown on every lead</b>Each rule that fired, with the value it matched, stays attached to the lead.</span></li>
                        </ol>
                        <p class="mt-4">A rule-based reader also pulls team size, timing and intent from the message. It is labelled "not AI" in the product. If you switch on an AI provider with your own key, its answer is checked and falls back to the rules when malformed.</p>
                    </section>

                    <section id="routing" style="scroll-margin-top:6rem">
                        <p class="label">03 · Routing and the clock <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">An owner, a deadline, and a record of misses.</h2>
                        <div class="mt-4">
                            <x-site.plate image="sla" sizes="(min-width: 992px) 50vw, 100vw" :pins="[[34, 34], [96, 23.5], [22.7, 74.6]]" alt="The Routewise response SLA settings with deadlines per tier, an explanation of how escalation works and a business-hours switch">
                                <b>Fig. 2</b> Response deadlines, escalation and working hours (demo data).
                            </x-site.plate>
                        </div>
                        <ol class="legend mt-5">
                            <li><span><b>Deadlines per tier</b>Minutes allowed for first contact, with a shorter fast track for strong buying intent and a second window after a reassignment.</span></li>
                            <li><span><b>Escalation, in order</b>Missed once: reassigned to the next best owner and the manager alerted. Missed again: the manager is alerted again. A late contact still counts, but the miss stays on the record.</span></li>
                            <li><span><b>Working hours</b>Optionally count only the minutes the office is open, so the team is measured fairly.</span></li>
                        </ol>
                        <p class="mt-4">An automatic instant reply never stops the clock; only a recorded human contact does.</p>
                    </section>

                    <section id="visibility" style="scroll-margin-top:6rem">
                        <p class="label">04 · Visibility <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">See where leads wait.</h2>
                        <div class="mt-4">
                            <x-site.plate image="dashboard" sizes="(min-width: 992px) 50vw, 100vw" :pins="[[39, 49], [96, 22], [96.5, 83.7]]" alt="The Routewise dashboard with lead counts, speed-to-lead figures, a lead flow chart by tier and a funnel from received to saved in the CRM">
                                <b>Fig. 3</b> Dashboard on demo data: speed to lead, what needs attention, and the funnel.
                            </x-site.plate>
                        </div>
                        <ol class="legend mt-5">
                            <li><span><b>Speed to lead</b>Median time to first contact and the share answered within the deadline.</span></li>
                            <li><span><b>Needs attention</b>Leads that failed to sync, are retrying or are held, in one count.</span></li>
                            <li><span><b>The funnel</b>Received, qualified, routed and saved in the CRM, so a drop is visible where it happens.</span></li>
                        </ol>
                        <p class="mt-4">The figures in these screens come from seeded demo data. They are not results from customers.</p>
                    </section>

                    <section id="teams" style="scroll-margin-top:6rem">
                        <p class="label">05 · Teams and workspaces <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">Separate customers, clear roles.</h2>
                        <ul class="ruled mt-4">
                            <li><span>Workspaces</span><p>Each customer's leads, owners, rules, sources and settings are separate. Isolation is enforced in the data layer and covered by automated tests.</p></li>
                            <li><span>Roles</span><p>Owner, admin, manager, member and viewer. Viewers read; members work leads; admins and owners manage settings and people.</p></li>
                            <li><span>Invitations</span><p>Links work for seven days and only for the invited, verified email address.</p></li>
                            <li><span>Audit log</span><p>Sign-ins, invitations, role changes and removals, with who and when.</p></li>
                        </ul>
                    </section>

                    <section id="not-yet" style="scroll-margin-top:6rem">
                        <p class="label">06 · Not built yet <span class="mark mark-planned ms-2">Planned</span></p>
                        <h2 class="display mt-2">Kept apart on purpose.</h2>
                        <p class="lede mt-3">These are on the roadmap. None of them exists in the product today, and nothing above depends on them.</p>
                        <div class="table-wrap mt-4">
                            <table class="tbl">
                                <caption class="visually-hidden">Planned capabilities</caption>
                                <thead><tr><th scope="col">Capability</th><th scope="col">What it would be</th><th scope="col">Status</th></tr></thead>
                                <tbody>
                                    <tr><th scope="row">CRM core</th><td>Contacts, companies, deals and pipelines inside Routewise, with import and export.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                                    <tr><th scope="row">Forecasting</th><td>Pipeline and revenue forecasts built on that data.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                                    <tr><th scope="row">Workflow builder</th><td>A visual way to chain actions after a lead event.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                                    <tr><th scope="row">AI assistance beyond reading messages</th><td>Suggested next steps and summaries, with the reasoning shown.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                                    <tr><th scope="row">Billing and paid plans</th><td>Subscriptions and invoices.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</div>

@include('site.partials.closing')
@endsection
