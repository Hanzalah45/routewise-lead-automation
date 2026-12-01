@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@php
    $product = config('app.name');
    $L = fn (string $k) => \App\Site\LegalFacts::html($k);
@endphp

@section('content')
@include('site.partials.draft-banner')
<section class="section-tight">
    <div class="wrap prose">
        <h1 class="fs-1">Privacy policy (draft)</h1>
        <p>This policy explains what personal data {{ $product }} handles, why, who sees it, how long it is kept and how to use your rights. It is run by {!! $L('entity') !!}, {!! $L('address') !!}. Privacy questions and requests: {!! $L('email') !!}.</p>

        <h2>1. Two roles, and why they matter</h2>
        <ul>
            <li><strong>Our customers' own customers.</strong> {{ $product }} is a tool that a business uses to answer the people who contact it. For those people's data (names, contact details, messages, bookings), the <strong>business</strong> decides the purpose and we process it for them. If you contacted a business that uses {{ $product }}, that business is who to ask first about your data; see section 8. Our <a href="{{ route('site.dpa') }}">data processing terms</a> set out what we promise to businesses.</li>
            <li><strong>Our own users and visitors.</strong> For the people who sign up for {{ $product }}, use our website or write to us, we decide how the data is used, and this policy is our notice to you.</li>
        </ul>

        <h2>2. What we handle</h2>
        <table class="tbl">
            <thead><tr><th scope="col">Whose data</th><th scope="col">What</th><th scope="col">Why</th></tr></thead>
            <tbody>
                <tr><td>People who use a workspace</td><td>Name, email address, a hashed password, role, optional two-factor details, sign-in and security events, and the actions recorded in the audit log (including IP address and time).</td><td>To run the account, keep it secure and show who did what.</td></tr>
                <tr><td>People who contact a business using {{ $product }}</td><td>What the business's form or channel passes in: name, email, phone, company, message, source and the consent reported. Then what the business's team records: notes, calls, messages, meetings, tags, custom fields, deals. Phone numbers are stored in a standard form.</td><td>So the business can answer, follow up and keep a record. Rule-based scoring (visible and editable by the business) sorts enquiries; it makes no decision with legal or similar effect on a person.</td></tr>
                <tr><td>People who book on a business's booking page</td><td>Name, email, optional phone and note, the time chosen, and that they agreed to be contacted about the booking.</td><td>To make the booking, confirm it, remind them and let them cancel with a private link.</td></tr>
                <tr><td>People who write to us through our website</td><td>The details typed, the time they agreed to our use of them, and a keyed hash of the IP address (not the address itself) used only to spot abuse.</td><td>To reply, and to prevent abuse.</td></tr>
                <tr><td>Visitors to our website and app</td><td>Only the cookies needed to sign in and stay safe (see <a href="{{ route('site.cookies') }}">Cookies</a>). No advertising or analytics cookies, no tracking pixels. Servers keep ordinary technical logs.</td><td>To work securely.</td></tr>
            </tbody>
        </table>
        <p>We do not knowingly handle data of children. {{ $product }} is for businesses and is not offered to anyone under 18.</p>

        <h2>3. Our legal bases (UK and EU)</h2>
        <p>For our own users: performing our contract with you (running the account), our legitimate interest in keeping the service secure and preventing abuse, our legal obligations (for example tax records), and your consent where we ask for it (for example the contact form). For the data of a business's own customers: the business's own basis, such as its legitimate interest in replying to an enquiry, a contract, or the person's consent. We do not decide that for the business.</p>

        <h2>4. Who else sees the data (our service providers)</h2>
        <p>We do not sell personal data and do not use it for advertising. We share it only with the providers that run the service for us, under contracts that limit them to doing so, and with the outside tools a business chooses to connect.</p>
        <table class="tbl">
            <thead><tr><th scope="col">Who</th><th scope="col">For what</th><th scope="col">When</th></tr></thead>
            <tbody>
                <tr><td>{!! $L('hosting') !!}</td><td>Hosting and storing the data, in {!! $L('hosting_country') !!}.</td><td>Always.</td></tr>
                <tr><td>{!! $L('mail_provider') !!}</td><td>Sending emails: sign-up and security messages, alerts, and emails written by a business's team or sent for a booking.</td><td>Always.</td></tr>
                <tr><td>A payment provider (for example Stripe)</td><td>Taking payment and issuing invoices. We do not see full card numbers.</td><td>Only once paid plans are switched on for you.</td></tr>
                <tr><td>WhatsApp Business (Meta), Zoom, Slack</td><td>Messages, calls or alerts, using the business's own account with that service.</td><td>Only if the business connects them.</td></tr>
                <tr><td>An AI reader (OpenAI or Anthropic)</td><td>Reading the text of an enquiry to suggest a category or a reply draft.</td><td>Off by default. Only if we switch it on for your workspace, and we will say so first. Drafts are never sent without a person pressing Send.</td></tr>
                <tr><td>A business's own tools: HubSpot, Pipedrive, a spreadsheet or web address, a calendar app</td><td>Receiving a copy of enquiries or meetings, using keys the business supplied.</td><td>Only if the business connects them. Once there, that tool's rules apply.</td></tr>
            </tbody>
        </table>
        <p>We may also disclose data when the law requires it, or to protect people from serious harm; where allowed we tell the business first.</p>

        <h2>5. Where the data is stored, and transfers</h2>
        <p>Data is stored in {!! $L('hosting_country') !!}. If a provider or a business's connected tool processes data outside the UK, the EEA or your own country, we rely on the safeguards the law provides for that, such as approved standard contractual clauses, and we choose providers that offer them.</p>

        <h2>6. How long we keep it</h2>
        <ul>
            <li><strong>While the workspace exists:</strong> enquiries and their history, contacts, meetings, messages and the audit log, so the business keeps its record.</li>
            <li><strong>When something is deleted:</strong> a contact, company or deal that a person deletes is held in a trash for 30 days so a mistake can be undone, then removed.</li>
            <li><strong>When a person asks to be erased:</strong> their personal details are removed from the enquiry and its messages, calls and notes, and what is held about them in custom fields. The enquiry stays in the business's reports as "Erased person" with no way back to who it was, so counts and response times remain true.</li>
            <li><strong>Technical logs:</strong> intake delivery logs 30 days; CRM and outside-tool sync logs 90 days; finished alert records 90 days.</li>
            <li><strong>After the account ends:</strong> 30 days to export, then deleted. Encrypted backups are overwritten as they rotate, within about 14 days after that.</li>
            <li><strong>Website messages:</strong> until we have answered them, then removed on request.</li>
        </ul>

        <h2>7. How we protect it</h2>
        <p>Each business's data is kept apart from every other business's, and inside a business people see only what their role allows. Connections use HTTPS. Passwords are hashed. Keys and tokens for outside tools are stored encrypted and never shown again. Sign-in has optional two-factor protection. Changes are recorded in an audit log. Backups are encrypted and taken nightly. Public booking and calendar links are secret and revocable. If we confirm a breach that affects personal data, we tell the affected business without undue delay, and within 72 hours of confirming it. No system is perfectly secure.</p>

        <h2>8. Your rights, and how to use them</h2>
        <ul>
            <li><strong>If you contacted a business that uses {{ $product }}:</strong> ask that business to see, correct, export or delete what it holds about you, or to stop contacting you. It has tools to do this in minutes. If you write to us, we pass your request to the business and tell you we did, unless the law says otherwise.</li>
            <li><strong>If you use or visited {{ $product }} yourself:</strong> you may ask us for access, correction, a copy, deletion, restriction or to object to our use of your data, and to withdraw consent. Write to {!! $L('email') !!}. We reply within 30 days (one month in the UK and EU).</li>
            <li>You may complain to your data protection authority, for example the ICO in the UK, your national authority in the EU, your state attorney general in the USA, or the data protection authority where you live. We would like the chance to put it right first.</li>
            <li><strong>California and other US states:</strong> we do not sell personal information and do not share it for cross-context advertising. For businesses' customer data we act as a service provider.</li>
        </ul>

        <h2>9. Automated decisions</h2>
        <p>Scoring and routing of enquiries follow rules that the business can see and change. They help order a list; a person makes every decision about whether and how to answer someone. We do not make decisions that have legal or similarly significant effects on anyone.</p>

        <h2>10. Changes</h2>
        <p>If we change this policy in a way that matters, we update the date above and tell workspace owners by email. Earlier versions are available on request.</p>
    </div>
</section>
@endsection
