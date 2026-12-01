@extends('layouts.article')

@section('body')
<p>{{ __('Routing decides who gets a new enquiry. It sounds minor until two reps both call the same person, or the best enquiry waits in a queue nobody is watching. There are three common ways to decide, and each one fails in a predictable way.') }}</p>

<h2>{{ __('Round robin') }}</h2>
<p>{{ __('Enquiries go to the next person in a rotation. It is simple and feels fair.') }}</p>
<ul>
    <li><strong>{{ __('Gets wrong:') }}</strong> {{ __('it ignores who is away, who is already busy, and who actually knows the market. An enquiry for Germany can land with someone who covers North America.') }}</li>
    <li><strong>{{ __('Use it when:') }}</strong> {{ __('everyone on the team is interchangeable and available during the same hours.') }}</li>
</ul>

<h2>{{ __('By region or segment') }}</h2>
<p>{{ __('Each person owns places or kinds of customer, for example a country list or "small business" versus "enterprise".') }}</p>
<ul>
    <li><strong>{{ __('Gets wrong:') }}</strong> {{ __('uneven demand. One owner can be flooded while another has nothing, and an enquiry from an uncovered country has nowhere to go.') }}</li>
    <li><strong>{{ __('Use it when:') }}</strong> {{ __('knowing the language, market or product line clearly matters for the first reply.') }}</li>
</ul>

<h2>{{ __('By capacity') }}</h2>
<p>{{ __('Each person declares how many new enquiries they can take a day, and routing stops sending enquiries to someone who is full.') }}</p>
<ul>
    <li><strong>{{ __('Gets wrong:') }}</strong> {{ __('on its own it ignores fit. It protects people from overload, not customers from a poor match.') }}</li>
</ul>

<h2>{{ __('Combine them, in an order you can explain') }}</h2>
<ol>
    <li>{{ __('Narrow to the people who cover the enquiry\'s region, then its segment.') }}</li>
    <li>{{ __('Among them, pick the one with the most room left today.') }}</li>
    <li>{{ __('If nobody fits, use a named fallback owner rather than leaving the enquiry unassigned.') }}</li>
    <li>{{ __('If the first person misses the reply deadline, move the enquiry to the next best owner and tell a manager.') }}</li>
</ol>
<p>{{ __('The last step matters most. Routing is a guess made in the first second; a deadline is what corrects a bad guess.') }}</p>

<h2>{{ __('Check it') }}</h2>
<p>{{ __('After two weeks, list enquiries by owner and by time to first reply. If one owner\'s enquiries wait much longer than another\'s, the problem is usually the rule, not the person.') }}</p>

<p>{{ __('HizFlow routes in this order (region, segment, remaining capacity, then reassignment on a missed deadline). See') }} <a href="{{ route('site.platform') }}#routing">{{ __('how routing and the response clock work') }}</a> {{ __('or the') }} <a href="{{ route('site.solutions') }}">{{ __('solutions overview') }}</a>.</p>
@endsection
