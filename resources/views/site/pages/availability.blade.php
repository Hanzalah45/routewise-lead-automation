@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">Product availability</p>
        <h1>What works today, <em>and what does not yet</em></h1>
        <p class="lede">Every capability has one of three labels, and each item is named. If something is not on the first list, do not assume it exists.</p>
        <ul class="ruled mt-4" style="max-width:46rem">
            <li><span class="mark mark-available" style="justify-self:start">Available</span><p>Works today. Covered by automated tests and checked on the running product.</p></li>
            <li><span class="mark mark-built" style="justify-self:start">Built</span><p>Written to the provider's documentation and tested with faked responses. Never run on a live account.</p></li>
            <li><span class="mark mark-planned" style="justify-self:start">Planned</span><p>Does not exist yet. A plan is not a promise of a date.</p></li>
        </ul>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="01" title="Available" />
        <div class="row g-5">
            <div class="col-lg-6">
                <h3 class="mb-3">Enquiry handling</h3>
                <ul class="ruled">
                    <li><span>Intake</span><p>Signed webhooks with a timestamp; duplicate and spam handling; enquiries from any form or tool that can send a signed request.</p></li>
                    <li><span>Scoring</span><p>Rules with points, tiers, a simulator, and the rules that fired kept on each enquiry.</p></li>
                    <li><span>Routing</span><p>By region, segment and daily capacity, with reassignment.</p></li>
                    <li><span>Response clock</span><p>Deadlines per tier, working hours, escalation to the next owner when one has capacity, manager alerts that go out by email when a mail service is configured and to Slack when a webhook is added (each alert shows sent, skipped or failed), and a source report.</p></li>
                    <li><span>Reading messages</span><p>A rule-based reader for intent, urgency, budget, timeline and team size. It is not AI, and the product says so.</p></li>
                    <li><span>Conversations</span><p>Messages are recorded on the enquiry. By default nothing is actually sent. A person can ask for a draft reply, labelled with who wrote it, and sends it themselves.</p></li>
                    <li><span>Next actions and meetings</span><p>Planned follow-ups with reminders and overdue alerts, meetings with an overlap check, a reminder and a downloadable calendar file, and a flag when a customer's reply needs a person.</p></li>
                    <li><span>Inbox</span><p>One list of who wrote last across email and WhatsApp. Customer emails arrive only when your mail service or automation forwards them to your signed address; unmatched messages wait for a manager.</p></li>
                </ul>
            </div>
            <div class="col-lg-6">
                <h3 class="mb-3">CRM, workspace and account</h3>
                <ul class="ruled">
                    <li><span>Built-in CRM</span><p>Contacts, companies, a deals board on a pipeline you can edit, notes, calls, meetings and tasks, and CSV and Excel import, and CSV export of all or selected enquiries.</p></li>
                    <li><span>Pipeline report</span><p>Open and weighted value, forecast by expected close month, win rate, sources that convert, owners and stalled deals.</p></li>
                    <li><span>Automations</span><p>Rule-based, inside the CRM only, recorded and loop-safe.</p></li>
                    <li><span>Teams and access</span><p>Five roles, invitations, an audit log, teams, a choice of what members can see, tightenable export and review permissions, and separate workspaces for each customer.</p></li>
                    <li><span>Plans and limits</span><p>A 14-day free trial with no card, backend-enforced limits, and read-only mode after expiry.</p></li>
                    <li><span>Signup</span><p>Email verification, password reset and onboarding with optional labelled sample data. The emails go through the configured mailer; sending through a real mail provider has not been verified.</p></li>
                </ul>
            </div>
        </div>
    </div>
</section>

<section class="section on-paper-2 rule-top">
    <div class="wrap">
        <x-site.section-head no="02" title="Built, but never run on a live account" />
        <div class="table-wrap">
            <table class="tbl">
                <caption class="visually-hidden">Capabilities that are built but unproven</caption>
                <thead><tr><th scope="col">Capability</th><th scope="col">What that means</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    <tr><th scope="row">WhatsApp Business (Cloud API)</th><td>Needs your own Meta business account. Written from Meta's documentation and tested with signed fake payloads. There is no screen to connect a number yet.</td><td><span class="mark mark-built">Built</span></td></tr>
                    <tr><th scope="row">Zoom Phone calls</th><td>Needs your own Zoom Phone account and app. Calls arrive as signed events, join an enquiry only when exactly one enquiry has the number, and an answered call never counts as first contact until a person confirms it. History sync and recording playback need a Server-to-Server OAuth app. Tested with signed fake events and faked responses, never against a live Zoom account.</td><td><span class="mark mark-built">Built</span></td></tr>
                    <tr><th scope="row">Customer email replies</th><td>A signed address that a mail service or automation tool posts customer emails to. It is not a Gmail or Outlook connection. Never fed by a live mail service.</td><td><span class="mark mark-built">Built</span></td></tr>
                    <tr><th scope="row">Email and Slack alerts</th><td>Alerts are delivered through your mail service and a Slack webhook. Tested with a fake mailer and faked Slack, never confirmed in a real inbox or channel.</td><td><span class="mark mark-built">Built</span></td></tr>
                    <tr><th scope="row">Online payment (Stripe)</th><td>Checkout, failed-payment handling, cancel and the customer portal through Stripe. Needs the operator's Stripe account. Tested with faked responses and locally signed events, never against live Stripe. Nothing can be bought until it is switched on.</td><td><span class="mark mark-built">Built</span></td></tr>
                    <tr><th scope="row">AI reading of messages</th><td>An optional provider with your own key, used for reading messages and for draft replies. Draft replies that name a price, a promise or a link are thrown away, and a person always sends. Answers are checked and fall back to the rules or a template. Never run against a live provider.</td><td><span class="mark mark-built">Built</span></td></tr>
                </tbody>
            </table>
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="03" title="Planned" />
        <div class="table-wrap">
            <table class="tbl">
                <caption class="visually-hidden">Planned capabilities</caption>
                <thead><tr><th scope="col">Capability</th><th scope="col">What it would be, and what exists today</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    <tr><th scope="row">Forecasting models</th><td>Forecasts that learn from your history. Today there is a weighted view and a forecast by expected close date, based on your own probabilities.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                    <tr><th scope="row">Visual workflow builder</th><td>A drag-and-drop way to chain actions. Today automations are written as rules in a form.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                    <tr><th scope="row">CRM depth</th><td>Gmail and Outlook mailbox sync, calendar sync, custom fields and a mobile app.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                    <tr><th scope="row">AI assistance beyond reading messages</th><td>Suggested next steps and summaries, with the reasoning shown.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                    <tr><th scope="row">Self-service data export and deletion</th><td>Today we do both by hand when asked.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                    <tr><th scope="row">Two-factor sign-in, a security audit</th><td>See the <a href="{{ route('site.security') }}">Security page</a> for what is and is not in place.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                    <tr><th scope="row">Spreadsheet export</th><td>Export to Excel files. Today export is CSV, which Excel opens.</td><td><span class="mark mark-planned">Planned</span></td></tr>
                </tbody>
            </table>
        </div>
        <p class="fine mt-3">Last reviewed {{ \Illuminate\Support\Carbon::parse(config('site.legal_updated'))->format('j F Y') }}. Spotted something that does not match the product? <a href="{{ route('site.contact', ['interest' => 'question']) }}">Tell us</a>.</p>
    </div>
</section>
@include('site.partials.closing')
@endsection
