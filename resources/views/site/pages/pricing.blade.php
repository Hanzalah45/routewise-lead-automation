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
        <p class="label">Pricing</p>
        @if(config('site.pilot.enabled'))
        <h1>Free to try, <em>then a founding pilot</em></h1>
        <p class="lede">Start with 14 free days. If it fits, the first customers can join a founding pilot with setup help. Regular paid plans are not announced yet, and nothing is charged without your explicit consent.</p>
        @else
        <h1>Free to try, <em>paid plans are not open yet</em></h1>
        <p class="lede">We would rather say that than print prices for something you cannot buy. When paid plans exist, their prices appear here first, and nothing is charged without your explicit consent.</p>
        @endif
    </div>
</section>

<section class="section">
    <div class="wrap">
        <div class="row g-5">
            <div class="col-lg-6">
                <div class="plan-col">
                    <p class="label">{{ $trial['name'] }}</p>
                    <div class="price">{{ $trial['price'] }}</div>
                    <p class="fine">{{ $trial['note'] }}</p>
                    <div class="mt-3">
                        @if($signup)
                            <a class="btn btn-ink btn-lg" href="{{ route('register') }}">{{ $trial['cta'] }}</a>
                        @else
                            <a class="btn btn-ink btn-lg" href="{{ route('site.contact', ['interest' => 'demo']) }}">Book a demo</a>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                @if(config('site.pilot.enabled'))
                @php($pilot = config('site.pilot'))
                <div class="plan-col">
                    <p class="label">{{ $pilot['name'] }}</p>
                    <div class="price">{{ $pilot['price'] }}</div>
                    <p class="fine">For {{ $pilot['term'] }}. {{ $pilot['users'] }} on the workspace. @foreach($pilot['points'] as $point){{ $point }}. @endforeach</p>
                    <div class="mt-3"><a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'paid_plans']) }}">Ask for a pilot place</a></div>
                </div>
                @else
                <div class="plan-col is-future">
                    <p class="label" style="color:var(--muted)">{{ $paid['name'] }}</p>
                    <div class="price">{{ $paid['price'] ?? 'Not announced yet' }}</div>
                    <p class="fine">{{ $paid['note'] }}</p>
                    <div class="mt-3"><a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'paid_plans']) }}">{{ $paid['cta'] }}</a></div>
                </div>
                @endif
            </div>
        </div>
    </div>
</section>

<section class="section on-paper-2 rule-top">
    <div class="wrap">
        <x-site.section-head no="01" title="What each option includes today" />
        <div class="table-wrap">
            <table class="tbl">
                <caption class="visually-hidden">Comparison of the free trial and paid plans</caption>
                <thead><tr><th scope="col">Capability</th><th scope="col">Free trial</th><th scope="col">Paid plans</th></tr></thead>
                <tbody>
                    <tr><th scope="row">Length</th><td>14 days from workspace creation</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Card required</th><td>No</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">After the period ends</th><td>Workspace becomes read-only; nothing is deleted</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Secure enquiry capture, scoring, routing, response clock</th><td class="yes">Included</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Roles, invitations, audit log</th><td class="yes">Included</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Workspaces per person</th><td>Up to 5</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Built-in CRM, pipeline, tasks, CSV, pipeline report</th><td class="yes">Included</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Rule-based automations</th><td>Up to {{ config('plans.plans.trial.limits.automations') }}</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Team members, including pending invitations</th><td>Up to {{ config('plans.plans.trial.limits.members') }}</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Enquiries received per month</th><td>Up to {{ number_format(config('plans.plans.trial.limits.leads_per_month')) }}</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Enquiry sources (places your enquiries arrive from)</th><td>Up to {{ config('plans.plans.trial.limits.sources') }}</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Contacts in the CRM</th><td>Up to {{ number_format(config('plans.plans.trial.limits.contacts')) }}</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Connecting your own WhatsApp number</th><td>Connect it yourself under Integrations</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Support</th><td>By email through the contact form, best effort</td><td class="no">Not defined yet</td></tr>
                </tbody>
            </table>
        </div>
        <p class="fine mt-3">These limits are the ones the product enforces today, read from the same configuration the app uses. A row says "Included" only when the product does it today.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="02" title="Questions people ask" />
        <ul class="ruled">
            <li><span>Do I need a card for the trial?</span><p>No. We do not ask for one and have no way to charge you.</p></li>
            <li><span>What happens after 14 days?</span><p>The workspace becomes read-only. You can still see your enquiries and manage your account. Nothing is deleted.</p></li>
            <li><span>Can I get my data out?</span><p>Enquiries and contacts export as CSV files from inside the app (managers and above can do it), and every person can download the data held about them from the Security page. For deals and activity history, email us through the contact form and we will send it.</p></li>
            <li><span>Is there a contract?</span><p>Nothing to sign for the trial. For the pilot you see the price and the cancellation terms before you pay. Our <a href="{{ route('site.terms') }}">draft terms</a> cover the trial.</p></li>
        </ul>
    </div>
</section>
@include('site.partials.closing')
@endsection
