@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">Platform</p>
        <h1>One path for every enquiry, <em>with the working shown</em></h1>
        <p class="lede">HizFlow sits between where enquiries come from and where your team works. Each stage below is shown on the real product with demo data. What is built but unproven, and what is only planned, is kept on its own page.</p>
    </div>
</section>

<div class="section">
    <div class="wrap">
        <div class="row g-5">
            <aside class="col-lg-3">
                <nav aria-label="On this page">
                    <ul class="index-nav">
                        <li><a href="#intake"><span>Intake</span></a></li>
                        <li><a href="#scoring"><span>Scoring</span></a></li>
                        <li><a href="#routing"><span>Routing and the clock</span></a></li>
                        <li><a href="#visibility"><span>Dashboard</span></a></li>
                        <li><a href="#crm"><span>Built-in CRM</span></a></li>
                        <li><a href="#reports"><span>Pipeline report</span></a></li>
                        <li><a href="#automations"><span>Automations</span></a></li>
                        <li><a href="#teams"><span>Teams and workspaces</span></a></li>
                        <li><a href="#billing"><span>Plans and limits</span></a></li>
                        <li><a href="{{ route('site.availability') }}"><span>Availability</span><span class="mono">&rarr;</span></a></li>
                    </ul>
                </nav>
            </aside>

            <div class="col-lg-9">
                <div class="platform-stack">
                    <section id="intake">
                        <p class="label">Intake <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">Only your own forms can create enquiries</h2>
                        <p class="lede mt-3">Each source has its own endpoint and secret. A request must carry a signature over its body and a fresh timestamp, so a leaked address cannot be used to plant or replay enquiries.</p>
                        <pre class="spec mt-4"><span class="c"># every request</span>
POST  /api/v1/webhooks/<span class="k">{source}</span>
X-Routewise-Signature: t=<span class="k">&lt;unix seconds&gt;</span>,v1=<span class="k">&lt;hex&gt;</span>

v1 = HMAC-SHA256( <span class="k">secret</span>, "&lt;t&gt;.&lt;raw body&gt;" )
<span class="c"># rejected when the timestamp is more than 300 s from server time</span></pre>
                        <p class="mt-4">Repeats are recognised by an external id and answered "already received". The same person arriving twice is linked, not doubled, and throwaway domains and spam phrases are held for review.</p>
                    </section>

                    <section id="scoring">
                        <p class="label">Scoring <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">A score a salesperson can argue with</h2>
                        <div class="mt-4">
                            <x-site.plate image="scoring" sizes="(min-width: 992px) 860px, 100vw" alt="The HizFlow scoring rules page with point values, switches and a simulator that lists the rules that fired for a sample lead">
                                Scoring rules and the simulator, on demo data.
                            </x-site.plate>
                        </div>
                        <ul class="points">
                            <li><b>Rules with points</b><span>Company email, senior title, named company, valid phone, buying words and priority markets add points. Personal and disposable emails subtract them.</span></li>
                            <li><b>A tier with thresholds</b><span>Hot from 70, warm from 35. Spam signals override the tier.</span></li>
                            <li><b>The breakdown on every enquiry</b><span>Each rule that fired, with the value it matched, stays attached to the enquiry.</span></li>
                        </ul>
                        <p class="mt-4">A rule-based reader also pulls team size, timing and intent from the message. The product labels it "not AI". An optional AI provider, using your own key, is built but has never run against a live provider; see <a href="{{ route('site.availability') }}">availability</a>.</p>
                    </section>

                    <section id="routing">
                        <p class="label">Routing and the clock <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">An owner, a deadline, and a record of misses</h2>
                        <div class="mt-4">
                            <x-site.plate image="sla" sizes="(min-width: 992px) 860px, 100vw" alt="The HizFlow response SLA settings with deadlines per tier, an explanation of how escalation works and a business-hours switch">
                                Response deadlines, escalation and working hours, on demo data.
                            </x-site.plate>
                        </div>
                        <ul class="points">
                            <li><b>Routed by region, segment and capacity</b><span>Owners declare where and what they cover and how many enquiries a day they can take. The reason for the choice is kept on the enquiry.</span></li>
                            <li><b>Deadlines per tier</b><span>Minutes allowed for first contact, with a shorter fast track for strong buying intent and a second window after a reassignment.</span></li>
                            <li><b>Escalation, in order</b><span>Missed once: reassigned to the next best owner when one has capacity, with a manager alert recorded in the outbox. Missed again: a second alert is recorded. Nothing is emailed or posted to Slack yet. A late contact still counts, but the miss stays on the record.</span></li>
                            <li><b>Working hours</b><span>Optionally count only the minutes the office is open, so the team is measured fairly.</span></li>
                        </ul>
                        <p class="mt-4">An automatic instant reply never stops the clock; only a recorded human contact does.</p>
                    </section>

                    <section id="visibility">
                        <p class="label">Dashboard <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">See where enquiries wait</h2>
                        <div class="mt-4">
                            <x-site.plate image="dashboard" sizes="(min-width: 992px) 860px, 100vw" alt="The HizFlow dashboard with lead counts, speed-to-lead figures, a lead flow chart by tier and a funnel from received to saved in the CRM">
                                The dashboard on demo data: speed to lead, what needs attention, and the funnel.
                            </x-site.plate>
                        </div>
                        <ul class="points">
                            <li><b>Speed to lead</b><span>Median time to first contact and the share answered within the deadline.</span></li>
                            <li><b>Needs attention</b><span>Enquiries that failed to sync, are retrying or are held, in one count.</span></li>
                            <li><b>The funnel</b><span>Received, qualified, routed and saved in the CRM, so a drop is visible where it happens.</span></li>
                        </ul>
                        <p class="mt-4">The figures in these screens come from seeded demo data. They are not results from customers.</p>
                    </section>

                    <section id="crm">
                        <p class="label">Built-in CRM <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">Enquiries land in a CRM that is already built in</h2>
                        <p class="lede mt-3">An enquiry becomes a contact, a company and a deal inside your workspace, once, with no duplicates. No outside CRM is needed.</p>
                        <div class="mt-4">
                            <x-site.plate image="deals" sizes="(min-width: 992px) 860px, 100vw" alt="The HizFlow deals board with columns for New, Qualified, Proposal, Negotiation and Won, each showing its deal count, total value and weighted value, and cards with a stage menu">
                                The deals board on demo data.
                            </x-site.plate>
                        </div>
                        <ul class="points">
                            <li><b>Totals per stage</b><span>Deal count and value for each stage, summed per currency and never converted.</span></li>
                            <li><b>Move a deal</b><span>A menu on every card moves it. Won and Lost close the deal, and moving it back reopens it; each move leaves a note.</span></li>
                            <li><b>Weighted value</b><span>Each open stage multiplies its value by a win probability that you set under Pipeline settings.</span></li>
                        </ul>
                        <ul class="ruled mt-4">
                            <li><span>Records</span><p>Contacts, companies and deals, with notes, calls, meetings and tasks that have due dates and show when overdue.</p></li>
                            <li><span>Pipeline</span><p>A default pipeline per workspace. Admins rename, add, reorder and delete stages; a stage with deals cannot be deleted.</p></li>
                            <li><span>CSV</span><p>Export contacts, and import them by email address: existing contacts are updated, new ones created, and any row that fails is reported by line number.</p></li>
                            <li><span>Still early</span><p>There is no email sync, no custom fields and no mobile app yet.</p></li>
                        </ul>
                    </section>

                    <section id="reports">
                        <p class="label">Pipeline report <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">Read the pipeline you have entered</h2>
                        <div class="mt-4">
                            <x-site.plate image="pipeline-report" sizes="(min-width: 992px) 860px, 100vw" alt="The HizFlow pipeline report with open deals, weighted value, win rate, an open pipeline table by stage, a forecast by expected close month and which sources become won deals">
                                The pipeline report on demo data.
                            </x-site.plate>
                        </div>
                        <ul class="points">
                            <li><b>Weighted value</b><span>A way to read the shape of the pipeline. The probabilities are your own estimates, so it is not a prediction.</span></li>
                            <li><b>Forecast by month</b><span>Open deals grouped by the month they are expected to close; overdue and undated deals are kept apart.</span></li>
                            <li><b>Sources that convert</b><span>Win rate and won value by the source on each deal's contact.</span></li>
                            <li><b>Owners and stalled deals</b><span>Deals by owner, and open deals nobody has touched for 14 days.</span></li>
                        </ul>
                        <p class="mt-4">The figures shown are synthetic demo data.</p>
                    </section>

                    <section id="automations">
                        <p class="label">Automations <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">Let the follow-up create itself</h2>
                        <p class="lede mt-3">Rule-based: when an enquiry is saved, misses its deadline or a deal changes stage, create a task, add a note, assign an owner or move the deal.</p>
                        <ul class="ruled mt-4">
                            <li><span>Where they act</span><p>Only inside your CRM.</p></li>
                            <li><span>Recorded</span><p>Every run is recorded, once per event.</p></li>
                            <li><span>Loop-safe</span><p>One automation cannot trigger another.</p></li>
                            <li><span>Limits</span><p>Up to three conditions and three actions each.</p></li>
                        </ul>
                    </section>

                    <section id="teams">
                        <p class="label">Teams and workspaces <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">Separate customers, clear roles</h2>
                        <ul class="ruled mt-4">
                            <li><span>Workspaces</span><p>Each customer's enquiries, owners, rules, sources and settings are separate. Isolation is enforced in the data layer and covered by automated tests.</p></li>
                            <li><span>Roles</span><p>Owner, admin, manager, member and viewer. Viewers read; members work enquiries; admins and owners manage settings and people.</p></li>
                            <li><span>Invitations</span><p>Links work for seven days and only for the invited, verified email address.</p></li>
                            <li><span>Audit log</span><p>Sign-ins, invitations, role changes and removals, with who and when.</p></li>
                        </ul>
                    </section>

                    <section id="billing">
                        <p class="label">Plans and limits <span class="mark mark-available ms-2">Available</span></p>
                        <h2 class="display mt-2">Limits the system enforces</h2>
                        <p class="lede mt-3">Team members, enquiry sources, contacts, automations and enquiries per month are limited by plan in the backend, and a limit never fails silently: you get a message, a skipped row with its reason, or a clear error to the sender. There is no online payment yet. <a href="{{ route('site.pricing') }}">See pricing</a>.</p>
                    </section>
                </div>
            </div>
        </div>
    </div>
</div>

@include('site.partials.closing')
@endsection
