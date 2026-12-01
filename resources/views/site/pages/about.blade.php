@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">{{ __('About') }}</p>
        <h1>{{ __('Small software,') }} <em>{{ __('honest about itself') }}</em></h1>
        <p class="lede">HizFlow is built by {{ config('site.company') }}. It does one job well: get each new enquiry to the right person quickly, and make the speed visible.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head no="01" title="{{ __('What we believe') }}" />
        <ul class="ruled">
            <li><span>{{ __('Explain every decision') }}</span><p>{{ __('A score, a route or a held enquiry always comes with its reason, so a person can disagree with it.') }}</p></li>
            <li><span>{{ __('Label what is simulated') }}</span><p>{{ __('If something has only been tested with fake responses, the product and this site say so.') }}</p></li>
            <li><span>{{ __('No invented proof') }}</span><p>{{ __('There are no logos, testimonials, ratings or statistics here, because we have none we could stand behind.') }}</p></li>
            <li><span>{{ __('Keep customers apart') }}</span><p>{{ __('Isolation is a tested rule of the data layer, not a sentence in a policy.') }}</p></li>
            <li><span>{{ __('Ask before charging') }}</span><p>{{ __('Nothing is billed without explicit consent.') }}</p></li>
        </ul>
    </div>
</section>

<section class="section on-paper-2 rule-top">
    <div class="wrap">
        <x-site.section-head no="02" title="{{ __('Where it stands') }}" />
        <div class="split">
            <p class="statement">{{ __('Early, working, and') }} <em>{{ __('not yet proven') }}</em> {{ __('by paying customers.') }}</p>
            <div class="stack-lg">
                <p>{{ __('HizFlow has a free trial, a public demo and an automated test suite. It does not yet have a roster of customers, a third-party security audit or a live-verified WhatsApp connection, and we would rather you heard that from us.') }}</p>
                <p>{{ __('HizFlow now includes a built-in CRM in an early form. Where it goes next (better forecasting, a visual workflow builder, email sync) is a plan, listed as such on the') }} <a href="{{ route('site.availability') }}">{{ __('availability page') }}</a>{{ __(', not a feature.') }}</p>
                <p><a class="btn btn-ink" href="{{ route('site.contact') }}">{{ __('Talk to us') }}</a></p>
            </div>
        </div>
    </div>
</section>
@endsection
