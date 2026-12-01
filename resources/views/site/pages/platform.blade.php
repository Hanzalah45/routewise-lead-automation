@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">{{ __('Platform') }}</p>
        <h1>{{ __('One path for every enquiry,') }} <em>{{ __('with the working shown') }}</em></h1>
        <p class="lede">{{ __('HizFlow sits between where enquiries come from and where your team works. Each stage below is shown on the real product with demo data. What is built but unproven, and what is only planned, is kept on its own page.') }}</p>
    </div>
</section>

<div class="section">
    <div class="wrap">
        <div class="row g-5">
            <aside class="col-lg-3">
                <nav aria-label="{{ __('On this page') }}">
                    <ul class="index-nav">
                        <li><a href="#intake"><span>{{ __('Intake') }}</span></a></li>
                        <li><a href="#scoring"><span>{{ __('Scoring') }}</span></a></li>
                        <li><a href="#routing"><span>{{ __('Routing and the clock') }}</span></a></li>
                        <li><a href="#visibility"><span>{{ __('Dashboard') }}</span></a></li>
                        <li><a href="#crm"><span>{{ __('Built-in CRM') }}</span></a></li>
                        <li><a href="#reports"><span>{{ __('Pipeline report') }}</span></a></li>
                        <li><a href="#automations"><span>{{ __('Automations') }}</span></a></li>
                        <li><a href="#teams"><span>{{ __('Teams and workspaces') }}</span></a></li>
                        <li><a href="#billing"><span>{{ __('Plans and limits') }}</span></a></li>
                        <li><a href="{{ route('site.availability') }}"><span>{{ __('Availability') }}</span><span class="mono">&rarr;</span></a></li>
                    </ul>
                </nav>
            </aside>

            <div class="col-lg-9">
                <div class="platform-stack">
                    <section id="intake">
                        <p class="label">{{ __('Intake') }} <span class="mark mark-available ms-2">{{ __('Available') }}</span></p>
                        <h2 class="display mt-2">{{ __('Only your own forms can create enquiries') }}</h2>
                        <p class="lede mt-3">{{ __('Each source has its own endpoint and secret. A request must carry a signature over its body and a fresh timestamp, so a leaked address cannot be used to plant or replay enquiries.') }}</p>
                        <pre class="spec mt-4"><span class="c">{{ __('# every request') }}</span>
POST  /api/v1/webhooks/<span class="k">{source}</span>
X-Routewise-Signature: t=<span class="k">&lt;unix seconds&gt;</span>,v1=<span class="k">&lt;hex&gt;</span>

v1 = HMAC-SHA256( <span class="k">{{ __('secret') }}</span>, "&lt;t&gt;.&lt;raw body&gt;" )
<span class="c">{{ __('# rejected when the timestamp is more than 300 s from server time') }}</span></pre>
                        <p class="mt-4">{{ __('Repeats are recognised by an external id and answered "already received". The same person arriving twice is linked, not doubled, and throwaway domains and spam phrases are held for review.') }}</p>
                    </section>

                    <section id="scoring">
                        <p class="label">{{ __('Scoring') }} <span class="mark mark-available ms-2">{{ __('Available') }}</span></p>
                        <h2 class="display mt-2">{{ __('A score a salesperson can argue with') }}</h2>
                        <div class="mt-4">
                            <x-site.plate image="scoring" sizes="(min-width: 992px) 860px, 100vw" alt="{{ __('The HizFlow scoring rules page with point values, switches and a simulator that lists the rules that fired for a sample lead') }}">
                                {{ __('Scoring rules and the simulator, on demo data.') }}
                            </x-site.plate>
                        </div>
                        <ul class="points">
                            <li><b>{{ __('Rules with points') }}</b><span>{{ __('Company email, senior title, named company, valid phone, buying words and priority markets add points. Personal and disposable emails subtract them.') }}</span></li>
                            <li><b>{{ __('A tier with thresholds') }}</b><span>{{ __('Hot from 70, warm from 35. Spam signals override the tier.') }}</span></li>
                            <li><b>{{ __('The breakdown on every enquiry') }}</b><span>{{ __('Each rule that fired, with the value it matched, stays attached to the enquiry.') }}</span></li>
                        </ul>
                        <p class="mt-4">{{ __('A rule-based reader also pulls team size, timing and intent from the message. The product labels it "not AI". An optional AI provider, using your own key, is built but has never run against a live provider; see') }} <a href="{{ route('site.availability') }}">{{ __('availability') }}</a>.</p>
                    </section>

                    <section id="routing">
                        <p class="label">{{ __('Routing and the clock') }} <span class="mark mark-available ms-2">{{ __('Available') }}</span></p>
                        <h2 class="display mt-2">{{ __('An owner, a deadline, and a record of misses') }}</h2>
                        <div class="mt-4">
                            <x-site.plate image="sla" sizes="(min-width: 992px) 860px, 100vw" alt="{{ __('The HizFlow response SLA settings with deadlines per tier, an explanation of how escalation works and a business-hours switch') }}">
                                {{ __('Response deadlines, escalation and working hours, on demo data.') }}
                            </x-site.plate>
                        </div>
                        <ul class="points">
                            <li><b>{{ __('Routed by region, segment and capacity') }}</b><span>{{ __('Owners declare where and what they cover and how many enquiries a day they can take. The reason for the choice is kept on the enquiry.') }}</span></li>
                            <li><b>{{ __('Deadlines per tier') }}</b><span>{{ __('Minutes allowed for first contact, with a shorter fast track for strong buying intent and a second window after a reassignment.') }}</span></li>
                            <li><b>{{ __('Escalation, in order') }}</b><span>{{ __('Missed once: reassigned to the next best owner when one has capacity, with a manager alert recorded in the outbox. Missed again: a second alert is recorded. Nothing is emailed or posted to Slack yet. A late contact still counts, but the miss stays on the record.') }}</span></li>
                            <li><b>{{ __('Working hours') }}</b><span>{{ __('Optionally count only the minutes the office is open, so the team is measured fairly.') }}</span></li>
                        </ul>
                        <p class="mt-4">{{ __('An automatic instant reply never stops the clock; only a recorded human contact does.') }}</p>
                    </section>

                    <section id="visibility">
                        <p class="label">{{ __('Dashboard') }} <span class="mark mark-available ms-2">{{ __('Available') }}</span></p>
                        <h2 class="display mt-2">{{ __('See where enquiries wait') }}</h2>
                        <div class="mt-4">
                            <x-site.plate image="dashboard" sizes="(min-width: 992px) 860px, 100vw" alt="{{ __('The HizFlow dashboard with lead counts, speed-to-lead figures, a lead flow chart by tier and a funnel from received to saved in the CRM') }}">
                                {{ __('The dashboard on demo data: speed to lead, what needs attention, and the funnel.') }}
                            </x-site.plate>
                        </div>
                        <ul class="points">
                            <li><b>{{ __('Speed to lead') }}</b><span>{{ __('Median time to first contact and the share answered within the deadline.') }}</span></li>
                            <li><b>{{ __('Needs attention') }}</b><span>{{ __('Enquiries that failed to sync, are retrying or are held, in one count.') }}</span></li>
                            <li><b>{{ __('The funnel') }}</b><span>{{ __('Received, qualified, routed and saved in the CRM, so a drop is visible where it happens.') }}</span></li>
                        </ul>
                        <p class="mt-4">{{ __('The figures in these screens come from seeded demo data. They are not results from customers.') }}</p>
                    </section>

                    <section id="crm">
                        <p class="label">{{ __('Built-in CRM') }} <span class="mark mark-available ms-2">{{ __('Available') }}</span></p>
                        <h2 class="display mt-2">{{ __('Enquiries land in a CRM that is already built in') }}</h2>
                        <p class="lede mt-3">{{ __('An enquiry becomes a contact, a company and a deal inside your workspace, once, with no duplicates. No outside CRM is needed.') }}</p>
                        <div class="mt-4">
                            <x-site.plate image="deals" sizes="(min-width: 992px) 860px, 100vw" alt="{{ __('The HizFlow deals board with columns for New, Qualified, Proposal, Negotiation and Won, each showing its deal count, total value and weighted value, and cards with a stage menu') }}">
                                {{ __('The deals board on demo data.') }}
                            </x-site.plate>
                        </div>
                        <ul class="points">
                            <li><b>{{ __('Totals per stage') }}</b><span>{{ __('Deal count and value for each stage, summed per currency and never converted.') }}</span></li>
                            <li><b>{{ __('Move a deal') }}</b><span>{{ __('A menu on every card moves it. Won and Lost close the deal, and moving it back reopens it; each move leaves a note.') }}</span></li>
                            <li><b>{{ __('Weighted value') }}</b><span>{{ __('Each open stage multiplies its value by a win probability that you set under Pipeline settings.') }}</span></li>
                        </ul>
                        <ul class="ruled mt-4">
                            <li><span>{{ __('Records') }}</span><p>{{ __('Contacts, companies and deals, with notes, calls, meetings and tasks that have due dates and show when overdue.') }}</p></li>
                            <li><span>{{ __('Pipeline') }}</span><p>{{ __('A default pipeline per workspace. Admins rename, add, reorder and delete stages; a stage with deals cannot be deleted.') }}</p></li>
                            <li><span>{{ __('CSV') }}</span><p>{{ __('Export contacts, and import them by email address: existing contacts are updated, new ones created, and any row that fails is reported by line number.') }}</p></li>
                            <li><span>{{ __('Still early') }}</span><p>{{ __('There is no email sync, no custom fields and no mobile app yet.') }}</p></li>
                        </ul>
                    </section>

                    <section id="reports">
                        <p class="label">{{ __('Pipeline report') }} <span class="mark mark-available ms-2">{{ __('Available') }}</span></p>
                        <h2 class="display mt-2">{{ __('Read the pipeline you have entered') }}</h2>
                        <div class="mt-4">
                            <x-site.plate image="pipeline-report" sizes="(min-width: 992px) 860px, 100vw" alt="{{ __('The HizFlow pipeline report with open deals, weighted value, win rate, an open pipeline table by stage, a forecast by expected close month and which sources become won deals') }}">
                                {{ __('The pipeline report on demo data.') }}
                            </x-site.plate>
                        </div>
                        <ul class="points">
                            <li><b>{{ __('Weighted value') }}</b><span>{{ __('A way to read the shape of the pipeline. The probabilities are your own estimates, so it is not a prediction.') }}</span></li>
                            <li><b>{{ __('Forecast by month') }}</b><span>{{ __('Open deals grouped by the month they are expected to close; overdue and undated deals are kept apart.') }}</span></li>
                            <li><b>{{ __('Sources that convert') }}</b><span>{{ __('Win rate and won value by the source on each deal\'s contact.') }}</span></li>
                            <li><b>{{ __('Owners and stalled deals') }}</b><span>{{ __('Deals by owner, and open deals nobody has touched for 14 days.') }}</span></li>
                        </ul>
                        <p class="mt-4">{{ __('The figures shown are synthetic demo data.') }}</p>
                    </section>

                    <section id="automations">
                        <p class="label">{{ __('Automations') }} <span class="mark mark-available ms-2">{{ __('Available') }}</span></p>
                        <h2 class="display mt-2">{{ __('Let the follow-up create itself') }}</h2>
                        <p class="lede mt-3">{{ __('Rule-based: when an enquiry is saved, misses its deadline or a deal changes stage, create a task, add a note, assign an owner or move the deal.') }}</p>
                        <ul class="ruled mt-4">
                            <li><span>{{ __('Where they act') }}</span><p>{{ __('Only inside your CRM.') }}</p></li>
                            <li><span>{{ __('Recorded') }}</span><p>{{ __('Every run is recorded, once per event.') }}</p></li>
                            <li><span>{{ __('Loop-safe') }}</span><p>{{ __('One automation cannot trigger another.') }}</p></li>
                            <li><span>{{ __('Limits') }}</span><p>{{ __('Up to three conditions and three actions each.') }}</p></li>
                        </ul>
                    </section>

                    <section id="teams">
                        <p class="label">{{ __('Teams and workspaces') }} <span class="mark mark-available ms-2">{{ __('Available') }}</span></p>
                        <h2 class="display mt-2">{{ __('Separate customers, clear roles') }}</h2>
                        <ul class="ruled mt-4">
                            <li><span>{{ __('Workspaces') }}</span><p>{{ __('Each customer\'s enquiries, owners, rules, sources and settings are separate. Isolation is enforced in the data layer and covered by automated tests.') }}</p></li>
                            <li><span>{{ __('Roles') }}</span><p>{{ __('Owner, admin, manager, member and viewer. Viewers read; members work enquiries; admins and owners manage settings and people.') }}</p></li>
                            <li><span>{{ __('Invitations') }}</span><p>{{ __('Links work for seven days and only for the invited, verified email address.') }}</p></li>
                            <li><span>{{ __('Audit log') }}</span><p>{{ __('Sign-ins, invitations, role changes and removals, with who and when.') }}</p></li>
                        </ul>
                    </section>

                    <section id="billing">
                        <p class="label">{{ __('Plans and limits') }} <span class="mark mark-available ms-2">{{ __('Available') }}</span></p>
                        <h2 class="display mt-2">{{ __('Limits the system enforces') }}</h2>
                        <p class="lede mt-3">{{ __('Team members, enquiry sources, contacts, automations and enquiries per month are limited by plan in the backend, and a limit never fails silently: you get a message, a skipped row with its reason, or a clear error to the sender. There is no online payment yet.') }} <a href="{{ route('site.pricing') }}">{{ __('See pricing') }}</a>.</p>
                    </section>
                </div>
            </div>
        </div>
    </div>
</div>

@include('site.partials.closing')
@endsection
