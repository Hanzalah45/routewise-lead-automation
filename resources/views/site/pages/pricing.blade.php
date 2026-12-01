@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
@php
    $signup = config('routewise.signup_enabled') && ! config('routewise.public_demo');
    [$trial, $paid] = config('site.plans');
@endphp
<section class="page-hero">
    <div class="wrap">
        <p class="label">{{ __('Pricing') }}</p>
        @if(config('site.pilot.enabled'))
        <h1>{{ __('Free to try,') }} <em>{{ __('then a founding pilot') }}</em></h1>
        <p class="lede">{{ __('Start with 14 free days. If it fits, the first customers can join a founding pilot with setup help. Regular paid plans are not announced yet, and nothing is charged without your explicit consent.') }}</p>
        @else
        <h1>{{ __('Free to try,') }} <em>{{ __('paid plans are not open yet') }}</em></h1>
        <p class="lede">{{ __('We would rather say that than print prices for something you cannot buy. When paid plans exist, their prices appear here first, and nothing is charged without your explicit consent.') }}</p>
        @endif
    </div>
</section>

<section class="section">
    <div class="wrap">
        <div class="row g-5">
            <div class="col-lg-6">
                <div class="plan-col">
                    <p class="label">{{ __($trial['name']) }}</p>
                    <div class="price">{{ __($trial['price']) }}</div>
                    <p class="fine">{{ __($trial['note']) }}</p>
                    <div class="mt-3">
                        @if($signup)
                            <a class="btn btn-ink btn-lg" href="{{ route('register') }}">{{ __($trial['cta']) }}</a>
                        @else
                            <a class="btn btn-ink btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">{{ __('Book a demo') }}</a>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                @if(config('site.pilot.enabled'))
                @php($pilot = config('site.pilot'))
                <div class="plan-col">
                    <p class="label">{{ __($pilot['name']) }}</p>
                    <div class="price">{{ __($pilot['price']) }}</div>
                    <p class="fine">{{ __('For :term.', ['term' => __($pilot['term'])]) }} {{ __($pilot['users']) }} {{ __('on the workspace.') }} @foreach($pilot['points'] as $point){{ __($point) }}. @endforeach</p>
                    <div class="mt-3"><a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'paid_plans']) }}">{{ __('Ask for a pilot place') }}</a></div>
                </div>
                @else
                <div class="plan-col is-future">
                    <p class="label" style="color:var(--muted)">{{ __($paid['name']) }}</p>
                    <div class="price">{{ __($paid['price'] ?? 'Not announced yet') }}</div>
                    <p class="fine">{{ __($paid['note']) }}</p>
                    <div class="mt-3"><a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'paid_plans']) }}">{{ __($paid['cta']) }}</a></div>
                </div>
                @endif
            </div>
        </div>
    </div>
</section>

<section class="section on-paper-2 rule-top">
    <div class="wrap">
        <x-site.section-head no="01" title="{{ __('What each option includes today') }}" />
        <div class="table-wrap">
            <table class="tbl">
                <caption class="visually-hidden">{{ __('Comparison of the free trial and paid plans') }}</caption>
                <thead><tr><th scope="col">{{ __('Capability') }}</th><th scope="col">{{ __('Free trial') }}</th><th scope="col">{{ __('Paid plans') }}</th></tr></thead>
                <tbody>
                    <tr><th scope="row">{{ __('Length') }}</th><td>{{ __('14 days from workspace creation') }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Card required') }}</th><td>{{ __('No') }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('After the period ends') }}</th><td>{{ __('Workspace becomes read-only; nothing is deleted') }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Secure enquiry capture, scoring, routing, response clock') }}</th><td class="yes">{{ __('Included') }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Roles, invitations, audit log') }}</th><td class="yes">{{ __('Included') }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Workspaces per person') }}</th><td>{{ __('Up to 5') }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Built-in CRM, pipeline, tasks, CSV, pipeline report') }}</th><td class="yes">{{ __('Included') }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Rule-based automations') }}</th><td>{{ __('Up to :n', ['n' => config('plans.plans.trial.limits.automations')]) }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Team members, including pending invitations') }}</th><td>{{ __('Up to :n', ['n' => config('plans.plans.trial.limits.members')]) }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Enquiries received per month') }}</th><td>{{ __('Up to :n', ['n' => number_format(config('plans.plans.trial.limits.leads_per_month'))]) }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Enquiry sources (places your enquiries arrive from)') }}</th><td>{{ __('Up to :n', ['n' => config('plans.plans.trial.limits.sources')]) }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Contacts in the CRM') }}</th><td>{{ __('Up to :n', ['n' => number_format(config('plans.plans.trial.limits.contacts'))]) }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Connecting your own WhatsApp number') }}</th><td>{{ __('Connect it yourself under Integrations') }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                    <tr><th scope="row">{{ __('Support') }}</th><td>{{ __('By email through the contact form, best effort') }}</td><td class="no">{{ __('Not defined yet') }}</td></tr>
                </tbody>
            </table>
        </div>
        <p class="fine mt-3">{{ __('These limits are the ones the product enforces today, read from the same configuration the app uses. A row says "Included" only when the product does it today.') }}</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="02" title="{{ __('Questions people ask') }}" />
        <ul class="ruled">
            <li><span>{{ __('Do I need a card for the trial?') }}</span><p>{{ __('No. We do not ask for one and have no way to charge you.') }}</p></li>
            <li><span>{{ __('What happens after 14 days?') }}</span><p>{{ __('The workspace becomes read-only. You can still see your enquiries and manage your account. Nothing is deleted.') }}</p></li>
            <li><span>{{ __('Can I get my data out?') }}</span><p>{{ __('Enquiries and contacts export as CSV files from inside the app (managers and above can do it), and every person can download the data held about them from the Security page. For deals and activity history, email us through the contact form and we will send it.') }}</p></li>
            <li><span>{{ __('Is there a contract?') }}</span><p>{{ __('Nothing to sign for the trial. For the pilot you see the price and the cancellation terms before you pay. Our') }} <a href="{{ route('site.terms') }}">{{ __('draft terms') }}</a> {{ __('cover the trial.') }}</p></li>
        </ul>
    </div>
</section>
@include('site.partials.closing')
@endsection
