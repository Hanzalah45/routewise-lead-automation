@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
@include('site.partials.draft-banner')
<section class="section-tight">
    <div class="container prose">
        <h1 class="fs-1">Privacy policy (draft)</h1>
        <h2>What we collect</h2>
        <ul>
            <li><strong>Account details:</strong> your name, email address and a hashed password.</li>
            <li><strong>Workspace content:</strong> the leads, owners, rules and settings you add, and the actions recorded in the audit log (including IP address and time).</li>
            <li><strong>Contact form:</strong> the details you type, the time you agreed to our use of them, and a keyed hash of your IP address that we use only to spot abuse.</li>
            <li><strong>Cookies:</strong> only those needed to keep you signed in and safe; see <a href="{{ route('site.cookies') }}">Cookies</a>.</li>
        </ul>
        <h2>Why</h2>
        <p>To run the service you asked for, keep it secure, and reply to your messages. We do not sell personal data and do not use it for advertising.</p>
        <h2>Leads you add</h2>
        <p>For the personal data of the people in your leads, you decide the purpose and we act on your instructions. You are responsible for telling those people about it and for having a lawful basis.</p>
        <h2>Who else sees it</h2>
        <p>Our hosting provider stores the data. If you switch on an optional AI reader or connect a CRM or WhatsApp, the lead text you send through them goes to that provider under your own account and terms. Nothing is sent to them unless you connect them.</p>
        <h2>How long we keep it</h2>
        <p>While your workspace exists. Contact-form messages are kept until we have answered them and then removed on request. Ask us to delete your workspace and we will do so.</p>
        <h2>Your rights</h2>
        <p>You can ask to see, correct, export or delete your data. There is no self-service button yet, so write to us through the <a href="{{ route('site.contact') }}">contact form</a> and we will do it by hand.</p>
        <h2>Open points before this is final</h2>
        <ul>
            <li>Name of the legal entity and its registered address.</li>
            <li>Hosting region and backup retention.</li>
            <li>Review by a lawyer for the places you operate in.</li>
        </ul>
    </div>
</section>
@endsection
