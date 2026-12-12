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
        <h1 class="fs-1">{{ __('Data processing terms (draft)') }}</h1>
        <p><a href="{{ route('site.dpa.download') }}">{{ __('Download these terms') }}</a> · <a href="{{ route('site.subprocessors') }}">{{ __('Sub-processors') }}</a></p>
        <p>{!! __('These terms apply when :entity ("we", the processor) handles personal data for a business that uses :product ("you", the controller) and form part of our', ['entity' => $L('entity'), 'product' => $product]) !!} <a href="{{ route('site.terms') }}">{{ __('terms of service') }}</a>{{ __('. They cover the personal data of the people who contact you, book with you, or are otherwise in your workspace. Where the law you are under uses other words (for example "business" and "service provider"), they mean the same roles.') }}</p>

        <h2>{{ __('1. What we process, and for what') }}</h2>
        <p><strong>{{ __('Purpose:') }}</strong> {!! __('providing :product to you: receiving enquiries, storing and showing them, timing and reminding replies, sending the messages and booking emails you or your team ask for, reporting, and copying data to the tools you connect.', ['product' => $product]) !!} <strong>{{ __('People:') }}</strong> {{ __('your customers, prospects, bookers and contacts, and your own team.') }} <strong>{{ __('Data:') }}</strong> {{ __('what you or your channels put in, as described in our') }} <a href="{{ route('site.privacy') }}">{{ __('privacy policy') }}</a>. <strong>{{ __('Duration:') }}</strong> {{ __('while your workspace exists, then as in section 8.') }}</p>

        <h2>{{ __('2. Our promises') }}</h2>
        <ul>
            <li>{{ __('We process the data only on your documented instructions, which are these terms and what you do in the product. If we believe an instruction breaks the law, we say so.') }}</li>
            <li>{{ __('People at our company who can reach the data are bound to confidentiality and have access only when needed to run or support the service.') }}</li>
            <li>{{ __('We do not sell the data, use it for advertising, or combine it with other customers\' data.') }}</li>
            <li>{{ __('We apply the security measures in section 4.') }}</li>
        </ul>

        <h2>{{ __('3. Other companies we use (sub-processors)') }}</h2>
        <p>{{ __('You agree that we may use the providers listed in our') }} <a href="{{ route('site.privacy') }}">{{ __('privacy policy') }}</a>{!! __(': hosting (:hosting, :hosting_country), email sending (:mail_provider), and, only when they apply to you, a payment provider. Services you connect yourself (WhatsApp, Zoom, Slack, HubSpot, Pipedrive, a web address, a calendar) are your own providers, not ours. We bind each sub-processor to terms no weaker than these, stay responsible for them, and tell you by email at least 30 days before adding or replacing one, so you may object. If you object for a good reason and we cannot resolve it, you may end the agreement without penalty.', ['hosting' => $L('hosting'), 'hosting_country' => $L('hosting_country'), 'mail_provider' => $L('mail_provider')]) !!}</p>

        <h2>{{ __('4. Security measures') }}</h2>
        <ul>
            <li>{{ __('Every business\'s data is separated from every other\'s, and inside a business access follows roles and visibility rules.') }}</li>
            <li>{{ __('Encryption in transit (HTTPS). Passwords hashed. Keys and tokens for outside tools encrypted at rest. Backups encrypted.') }}</li>
            <li>{{ __('Optional two-factor sign-in, sign-in throttling, and an audit log of changes with who made them.') }}</li>
            <li>{{ __('Public links (booking cancellation, calendar feeds) are secret, rate-limited and revocable. Outside addresses we call for you are checked so they cannot reach private networks.') }}</li>
            <li>{{ __('Nightly backups, a documented restore check, health monitoring and alerts to us when something fails.') }}</li>
            <li>{{ __('Software dependencies are checked for known vulnerabilities before each release.') }}</li>
        </ul>

        <h2>{{ __('5. Helping you with people\'s rights') }}</h2>
        <p>{!! __(':product lets you find, export and erase everything held about one person, undo a deletion within 30 days, and record who agreed to be contacted. If a person writes to us directly, we pass the request to you and do not answer it ourselves unless the law requires. We help you with impact assessments and consultations with authorities, within reason and on request.', ['product' => $product]) !!}</p>

        <h2>{{ __('6. Personal data breaches') }}</h2>
        <p>{{ __('If we confirm a breach that affects your data, we tell you without undue delay and within 72 hours, saying what happened, what data is affected, what we have done and what we advise you to do, so you can meet your own duty to notify.') }}</p>

        <h2>{{ __('7. International transfers') }}</h2>
        <p>{!! __('Data is stored in :hosting_country. If it is moved or accessed from another country, we use the safeguards the law requires, such as approved standard contractual clauses, and tell you on request which ones.', ['hosting_country' => $L('hosting_country')]) !!}</p>

        <h2>{{ __('8. Return and deletion') }}</h2>
        <p>{{ __('You can export your data yourself at any time. When the agreement ends we keep the data for 30 days so you can export it (or delete sooner if you ask in writing), then delete it. Copies in encrypted backups are overwritten as backups rotate, within about 14 days after that. We keep what the law requires us to keep, such as invoices, and nothing else.') }}</p>

        <h2>{{ __('9. Proof and audits') }}</h2>
        <p>{{ __('On request, and not more than once a year unless a breach has happened or an authority requires it, we give you the information needed to show we follow these terms, and we allow a reasonable review by you or an auditor you appoint, under confidentiality, during working hours, at your cost.') }}</p>

        <h2>{{ __('10. Your side') }}</h2>
        <p>{{ __('You promise that you have the right to give us the data and to have us process it as described, that people have been told what they must be told, and that you have a lawful basis, and consent where required, for contacting them. You remain responsible for your instructions and for what your team does in the workspace.') }}</p>

        <h2>{{ __('11. Liability, law and order of terms') }}</h2>
        <p>{!! __('The limits in our terms of service apply to these terms. If these terms and the terms of service differ about personal data, these terms win. :law', ['law' => $L('law')]) !!}</p>

        <h2>{{ __('12. Contact') }}</h2>
        <p>{!! __('Data protection questions and requests: :email.', ['email' => $L('email')]) !!}</p>
    </div>
</section>
@endsection
