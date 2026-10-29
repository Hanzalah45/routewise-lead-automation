@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="hero pb-4">
    <div class="container">
        <p class="eyebrow">Solutions</p>
        <h1>Built for teams where the first reply decides the sale.</h1>
        <p class="lede mt-3">These are typical situations Routewise is designed for. They are scenarios, not customer stories: we have no customers to quote yet and will not invent any.</p>
    </div>
</section>

<section class="section-tight">
    <div class="container">
        <div class="row g-4">
            @foreach([
                ['Agencies', 'bi-briefcase', 'Leads for several clients arrive from many forms.', 'Create a workspace per client so rules, owners and reports never mix. Add the client as a viewer if they want to watch response times.'],
                ['Real estate', 'bi-house-door', 'Enquiries come in by region and property type.', 'Route by region to the right agent, balance by daily capacity, and escalate an unanswered enquiry before it goes to another agency.'],
                ['Software sales', 'bi-laptop', 'Demo requests mix with students and spam.', 'Score on job title and company, hold throwaway addresses, and send the strong ones to a rep with a 15-minute deadline.'],
                ['Service businesses', 'bi-tools', 'Quote requests arrive after hours.', 'Business-hours-aware deadlines start the clock when the office opens, so the team is measured fairly.'],
            ] as [$name, $icon, $problem, $how])
                <div class="col-md-6"><div class="card-s"><span class="icon-s"><i class="bi {{ $icon }}"></i></span><h3>{{ $name }}</h3><p><strong>Situation:</strong> {{ $problem }}</p><p>{{ $how }}</p></div></div>
            @endforeach
        </div>
    </div>
</section>

<section class="section band-paper">
    <div class="container">
        <h2>Is it a fit?</h2>
        <div class="row g-4 mt-1">
            <div class="col-md-6"><h3>A good fit if</h3><ul><li>Leads arrive from web forms or tools that can send a webhook.</li><li>You already have a CRM, or are happy to start with the bundled sandbox.</li><li>You want response time to be measured and visible.</li></ul></div>
            <div class="col-md-6"><h3>Not yet a fit if</h3><ul><li>You need a full CRM with deals and pipelines inside the same product.</li><li>You need a paid plan today. Billing is not open.</li><li>You need a live HubSpot, Pipedrive, Zoho or WhatsApp connection proven in production. Those adapters are built and tested with faked responses only.</li></ul></div>
        </div>
    </div>
</section>
@include('site.partials.cta')
@endsection
