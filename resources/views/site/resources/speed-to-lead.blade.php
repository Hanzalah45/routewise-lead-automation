@extends('layouts.article')

@section('body')
<p>{{ __('"Speed to lead" is the time between a person asking for contact and a human actually responding. It is easy to say and surprisingly rarely measured.') }}</p>

<h2>{{ __('Count the right thing') }}</h2>
<p>{{ __('Measure the first') }} <em>{{ __('human') }}</em> {{ __('response, not the automatic "thanks, we got your message" email. Start the clock when the enquiry is received and stop it when someone calls, writes or meets them. Record the channel, so you can see which one works.') }}</p>

<h2>{{ __('Respect working hours') }}</h2>
<p>{{ __('A form submitted at 23:00 should not count as an eight-hour failure at 07:00 if your team starts at 09:00. Start the clock when the office opens, and say so in the report. Otherwise the number is unfair and people stop trusting it.') }}</p>

<h2>{{ __('Pick a deadline you can keep') }}</h2>
<ol>
    <li>{{ __('Look at your last 50 enquiries and find the median time to first response.') }}</li>
    <li>{{ __('Set the deadline for your best enquiries a little below that, not at an ideal number from a blog post.') }}</li>
    <li>{{ __('Review after two weeks. Tighten it only if the team is meeting it.') }}</li>
</ol>

<h2>{{ __('Make misses visible') }}</h2>
<p>{{ __('A deadline nobody sees is a wish. Show the enquiries that are about to miss it, and reassign them when the owner is away. Compare sources, too: a source that is always answered slowly usually points at a routing problem rather than a lazy team.') }}</p>

<h2>{{ __('What to avoid') }}</h2>
<ul>
    <li>{{ __('Counting automatic replies as a response.') }}</li>
    <li>{{ __('Averages that one weekend enquiry can distort. Use the median and the share answered within the deadline.') }}</li>
    <li>{{ __('Blaming a person before checking that the enquiry reached the right one.') }}</li>
</ul>

<p>{{ __('HizFlow runs this clock for you:') }} <a href="{{ route('site.platform') }}#routing">{{ __('deadlines per tier, working hours and escalation') }}</a>.</p>
@endsection
