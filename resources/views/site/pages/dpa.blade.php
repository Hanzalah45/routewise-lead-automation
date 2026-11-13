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
        <h1 class="fs-1">Data processing terms (draft)</h1>
        <p>These terms apply when {!! $L('entity') !!} ("we", the processor) handles personal data for a business that uses {{ $product }} ("you", the controller) and form part of our <a href="{{ route('site.terms') }}">terms of service</a>. They cover the personal data of the people who contact you, book with you, or are otherwise in your workspace. Where the law you are under uses other words (for example "business" and "service provider"), they mean the same roles.</p>

        <h2>1. What we process, and for what</h2>
        <p><strong>Purpose:</strong> providing {{ $product }} to you: receiving enquiries, storing and showing them, timing and reminding replies, sending the messages and booking emails you or your team ask for, reporting, and copying data to the tools you connect. <strong>People:</strong> your customers, prospects, bookers and contacts, and your own team. <strong>Data:</strong> what you or your channels put in, as described in our <a href="{{ route('site.privacy') }}">privacy policy</a>. <strong>Duration:</strong> while your workspace exists, then as in section 8.</p>

        <h2>2. Our promises</h2>
        <ul>
            <li>We process the data only on your documented instructions, which are these terms and what you do in the product. If we believe an instruction breaks the law, we say so.</li>
            <li>People at our company who can reach the data are bound to confidentiality and have access only when needed to run or support the service.</li>
            <li>We do not sell the data, use it for advertising, or combine it with other customers' data.</li>
            <li>We apply the security measures in section 4.</li>
        </ul>

        <h2>3. Other companies we use (sub-processors)</h2>
        <p>You agree that we may use the providers listed in our <a href="{{ route('site.privacy') }}">privacy policy</a>: hosting ({!! $L('hosting') !!}, {!! $L('hosting_country') !!}), email sending ({!! $L('mail_provider') !!}), and, only when they apply to you, a payment provider. Services you connect yourself (WhatsApp, Zoom, Slack, HubSpot, Pipedrive, a web address, a calendar) are your own providers, not ours. We bind each sub-processor to terms no weaker than these, stay responsible for them, and tell you by email at least 30 days before adding or replacing one, so you may object. If you object for a good reason and we cannot resolve it, you may end the agreement without penalty.</p>

        <h2>4. Security measures</h2>
        <ul>
            <li>Every business's data is separated from every other's, and inside a business access follows roles and visibility rules.</li>
            <li>Encryption in transit (HTTPS). Passwords hashed. Keys and tokens for outside tools encrypted at rest. Backups encrypted.</li>
            <li>Optional two-factor sign-in, sign-in throttling, and an audit log of changes with who made them.</li>
            <li>Public links (booking cancellation, calendar feeds) are secret, rate-limited and revocable. Outside addresses we call for you are checked so they cannot reach private networks.</li>
            <li>Nightly backups, a documented restore check, health monitoring and alerts to us when something fails.</li>
            <li>Software dependencies are checked for known vulnerabilities before each release.</li>
        </ul>

        <h2>5. Helping you with people's rights</h2>
        <p>{{ $product }} lets you find, export and erase everything held about one person, undo a deletion within 30 days, and record who agreed to be contacted. If a person writes to us directly, we pass the request to you and do not answer it ourselves unless the law requires. We help you with impact assessments and consultations with authorities, within reason and on request.</p>

        <h2>6. Personal data breaches</h2>
        <p>If we confirm a breach that affects your data, we tell you without undue delay and within 72 hours, saying what happened, what data is affected, what we have done and what we advise you to do, so you can meet your own duty to notify.</p>

        <h2>7. International transfers</h2>
        <p>Data is stored in {!! $L('hosting_country') !!}. If it is moved or accessed from another country, we use the safeguards the law requires, such as approved standard contractual clauses, and tell you on request which ones.</p>

        <h2>8. Return and deletion</h2>
        <p>You can export your data yourself at any time. When the agreement ends we keep the data for 30 days so you can export it (or delete sooner if you ask in writing), then delete it. Copies in encrypted backups are overwritten as backups rotate, within about 14 days after that. We keep what the law requires us to keep, such as invoices, and nothing else.</p>

        <h2>9. Proof and audits</h2>
        <p>On request, and not more than once a year unless a breach has happened or an authority requires it, we give you the information needed to show we follow these terms, and we allow a reasonable review by you or an auditor you appoint, under confidentiality, during working hours, at your cost.</p>

        <h2>10. Your side</h2>
        <p>You promise that you have the right to give us the data and to have us process it as described, that people have been told what they must be told, and that you have a lawful basis, and consent where required, for contacting them. You remain responsible for your instructions and for what your team does in the workspace.</p>

        <h2>11. Liability, law and order of terms</h2>
        <p>The limits in our terms of service apply to these terms. If these terms and the terms of service differ about personal data, these terms win. {!! $L('law') !!}</p>

        <h2>12. Contact</h2>
        <p>Data protection questions and requests: {!! $L('email') !!}.</p>
    </div>
</section>
@endsection
