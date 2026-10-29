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
        <h1>Free to try. <em>Paid plans are not open yet.</em></h1>
        <p class="lede">We would rather say that than print prices for something you cannot buy. When paid plans exist, their prices appear here first, and nothing is charged without your explicit consent.</p>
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
                <div class="plan-col is-future">
                    <p class="label" style="color:var(--muted)">{{ $paid['name'] }}</p>
                    <div class="price">{{ $paid['price'] ?? 'Not announced yet' }}</div>
                    <p class="fine">{{ $paid['note'] }}</p>
                    <div class="mt-3"><a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => 'paid_plans']) }}">{{ $paid['cta'] }}</a></div>
                </div>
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
                    <tr><th scope="row">Signed intake, scoring, routing, response clock</th><td class="yes">Included</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Roles, invitations, audit log</th><td class="yes">Included</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Workspaces per person</th><td>Up to 5</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Limits on leads or team members</th><td>None enforced today</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Your own CRM or WhatsApp connection</th><td>Settings only; the connect screens are not built yet</td><td class="no">Not defined yet</td></tr>
                    <tr><th scope="row">Support</th><td>By email through the contact form, best effort</td><td class="no">Not defined yet</td></tr>
                </tbody>
            </table>
        </div>
        <p class="fine mt-3">A row says "Included" only when the product does it today. Anything the product does not enforce is stated as such rather than promised.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="02" title="Questions people ask" />
        <ul class="ruled">
            <li><span>Do I need a card for the trial?</span><p>No. We do not ask for one and have no way to charge you.</p></li>
            <li><span>What happens after 14 days?</span><p>The workspace becomes read-only. You can still see your leads and manage your account. Nothing is deleted.</p></li>
            <li><span>Can I get my data out?</span><p>There is no export button yet. Email us through the contact form and we will send it.</p></li>
            <li><span>Is there a contract?</span><p>Nothing to sign, because no paid plan exists. Our <a href="{{ route('site.terms') }}">draft terms</a> cover the trial.</p></li>
        </ul>
    </div>
</section>
@include('site.partials.closing')
@endsection
