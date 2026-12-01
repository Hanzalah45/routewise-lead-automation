@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="page-hero">
    <div class="wrap">
        <p class="label">{{ __('Solutions') }}</p>
        <h1>{{ __('For teams that get enquiries and need the first reply') }} <em>{{ __('to happen') }}</em></h1>
        <p class="lede">{{ __('HizFlow is built around one job: every enquiry gets an owner and a deadline, and what happens next is on the record. This page describes who does what in that job. It is written from how the product works, not from customer stories. There are no customers to quote yet.') }}</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head title="{{ __('Three people, one job') }}" />
        <div class="split">
            <p class="statement">{{ __('Each role sees the part of the enquiry they') }} <em>{{ __('need.') }}</em></p>
            <ul class="ruled">
                <li><span>{{ __('The person who replies') }}</span><p>{{ __('An enquiry list with tier, owner and the time left to respond, and an enquiry record that shows why it was routed to them and what the message says.') }}</p></li>
                <li><span>{{ __('The manager') }}</span><p>{{ __('Response time by source, which deadlines were missed and what happened next. Viewers can read all of it without being able to change anything.') }}</p></li>
                <li><span>{{ __('The person setting it up') }}</span><p>{{ __('Scoring rules, owners with regions and capacity, and deadlines, all in forms, with a simulator that scores a made-up enquiry before a rule goes live.') }}</p></li>
            </ul>
        </div>
    </div>
</section>

<section class="section on-paper-2 rule-top">
    <div class="wrap">
        <x-site.section-head title="{{ __('How routing reads, in plain text') }}" />
        <div class="split flip">
            <pre class="spec"><span class="c">{{ __('# routing, in words the team can read') }}</span>
enquiry from  <span class="k">{{ __('US') }}</span>, segment <span class="k">{{ __('smb') }}</span>
  &rarr; owner who covers US
  &rarr; with capacity left today
  &rarr; else the next best owner

<span class="c">{{ __('# a buying-intent enquiry') }}</span>
deadline   <span class="k">{{ __('5 min') }}</span> (fast track)
missed     reassign when another owner has capacity,
           record a manager alert</pre>
            <div class="stack-lg">
                <p>{{ __('Owners declare the regions and segments they cover and how many enquiries a day they can take. The router picks the best match and keeps its reason on the enquiry. When a deadline is missed it picks again, excluding the owner who missed it.') }}</p>
                <p class="fine">{{ __('This is the idea in plain text. In the product it is set in the Owners and Response SLA screens. The manager alert is recorded in an outbox in the app; it is not emailed or posted to Slack yet.') }}</p>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <x-site.section-head title="{{ __('Seeing where leads wait') }}" />
        <div class="split">
            <div class="stack-lg">
                <p>{{ __('The source report compares sources by volume, quality and time to first contact. A source that is always answered slowly usually points at routing or capacity, not at people.') }}</p>
                <p>{{ __('The pipeline report shows open and weighted value, forecast by expected close month, win rate and stalled deals. It reads the pipeline you have entered. It is not a forecasting model, and the availability page says what is planned.') }}</p>
            </div>
            <x-site.plate image="source-report" sizes="(min-width: 992px) 700px, 100vw" alt="{{ __('The HizFlow source report comparing lead sources by volume, quality and how quickly their leads get a first response') }}">
                {{ __('Source report on demo data: which sources are answered quickly, and which are not.') }}
            </x-site.plate>
        </div>
    </div>
</section>

<section class="section on-paper-2 rule-top">
    <div class="wrap">
        <x-site.section-head title="{{ __('Is it a fit today?') }}" />
        <div class="row g-5">
            <div class="col-md-6"><h3>{{ __('A good fit when') }}</h3><ul class="ruled mt-3"><li><span>{{ __('Intake') }}</span><p>{{ __('Enquiries arrive from web forms or tools that can send a signed webhook.') }}</p></li><li><span>{{ __('Team') }}</span><p>{{ __('More than one person can own an enquiry, so routing and deadlines matter.') }}</p></li><li><span>{{ __('CRM') }}</span><p>{{ __('You are happy to keep enquiries, contacts and deals in HizFlow\'s own CRM.') }}</p></li><li><span>{{ __('Goal') }}</span><p>{{ __('You want response time measured and visible.') }}</p></li></ul></div>
            <div class="col-md-6"><h3>{{ __('Not yet a fit when') }}</h3><ul class="ruled mt-3"><li><span>{{ __('CRM') }}</span><p>{{ __('You need a mature CRM with email sync, custom fields or a mobile app. The built-in one is early.') }}</p></li><li><span>{{ __('Alerts') }}</span><p>{{ __('You need missed-deadline alerts delivered by email or Slack. They are recorded, not sent.') }}</p></li><li><span>{{ __('Plan') }}</span><p>{{ __('You need a paid plan today. Billing is not open.') }}</p></li><li><span>{{ __('Channels') }}</span><p>{{ __('You need WhatsApp proven in production. That adapter is built and tested with faked responses only.') }}</p></li></ul></div>
        </div>
        <p class="mt-5">{{ __('Which kinds of teams get the most from it is something we want to learn from real use before naming segments. If you try it,') }} <a href="{{ route('site.contact', ['interest' => 'question']) }}">{{ __('tell us how you use it') }}</a>.</p>
    </div>
</section>

@include('site.partials.closing')
@endsection
