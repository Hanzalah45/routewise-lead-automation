@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">About</p>
        <h1>Small software, <em>honest about itself.</em></h1>
        <p class="lede">Routewise is built by {{ config('site.company') }}. It does one job well: get each new lead to the right person quickly, and make the speed visible.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="01" title="What we believe" />
        <ul class="ruled">
            <li><span>Explain every decision</span><p>A score, a route or a held lead always comes with its reason, so a person can disagree with it.</p></li>
            <li><span>Label what is simulated</span><p>If something has only been tested with fake responses, the product and this site say so.</p></li>
            <li><span>No invented proof</span><p>There are no logos, testimonials, ratings or statistics here, because we have none we could stand behind.</p></li>
            <li><span>Keep customers apart</span><p>Isolation is a tested rule of the data layer, not a sentence in a policy.</p></li>
            <li><span>Ask before charging</span><p>Nothing is billed without explicit consent.</p></li>
        </ul>
    </div>
</section>

<section class="section on-paper-2 rule-top">
    <div class="wrap">
        <x-site.section-head no="02" title="Where it stands" />
        <div class="split">
            <p class="statement">Early, working, and <em>not yet proven</em> by paying customers.</p>
            <div class="stack-lg">
                <p>Routewise has a free trial, a public demo and an automated test suite. It does not yet have a roster of customers, a third-party security audit or a live-verified WhatsApp connection, and we would rather you heard that from us.</p>
                <p>Routewise now includes a built-in CRM in an early form. Where it goes next (better forecasting, a visual workflow builder, email sync) is a plan, listed as such on the <a href="{{ route('site.platform') }}#not-yet">Platform page</a>, not a feature.</p>
                <p><a class="btn btn-ink" href="{{ route('site.contact') }}">Talk to us</a></p>
            </div>
        </div>
    </div>
</section>
@endsection
