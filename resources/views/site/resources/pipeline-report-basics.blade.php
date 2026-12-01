@extends('layouts.article')

@section('body')
<p>{{ __('A pipeline report summarises the deals you are working on. Read carefully it shows where deals pile up; read carelessly it gives a confident number that means very little. Here is what the common figures can and cannot tell you.') }}</p>

<h2>{{ __('Open value and weighted value') }}</h2>
<p>{{ __('Open value is the sum of the amounts of deals that are not yet won or lost. Weighted value multiplies each deal by a win probability attached to its stage, for example 25% for "Qualified" and 75% for "Negotiation".') }}</p>
<ul>
    <li><strong>{{ __('Can tell you:') }}</strong> {{ __('how the pipeline is shaped, and whether it is top-heavy with early stages.') }}</li>
    <li><strong>{{ __('Cannot tell you:') }}</strong> {{ __('what will close. The probabilities are estimates someone typed in. Until you have compared them with what really happened, treat the weighted number as a reading aid, not a forecast.') }}</li>
</ul>

<h2>{{ __('Win rate') }}</h2>
<p>{{ __('Win rate is deals won divided by deals won plus lost, over a period.') }}</p>
<ul>
    <li>{{ __('Count only deals that were') }} <em>{{ __('closed') }}</em> {{ __('in the period. Open deals have not decided yet, and including them lowers the rate for no reason.') }}</li>
    <li>{{ __('With ten decided deals, one deal moves the rate by ten points. Look at the counts beside the percentage.') }}</li>
    <li>{{ __('Compare like with like: a rate for small deals and a rate for large ones are different numbers.') }}</li>
</ul>

<h2>{{ __('Forecast by close month') }}</h2>
<p>{{ __('Grouping open deals by expected close date shows when you expect revenue to land. Two cautions: deals without a date are invisible in it, and deals whose date has passed are a data-quality signal, not income. Keep both in their own rows.') }}</p>

<h2>{{ __('Stalled deals') }}</h2>
<p>{{ __('A deal that nobody has touched for two weeks is either dead or neglected. Listing them is one of the most useful and least glamorous things a report can do: someone should either move them forward or close them as lost.') }}</p>

<h2>{{ __('Which sources become deals') }}</h2>
<p>{{ __('Comparing sources by deals created and won shows which channels bring buyers rather than enquiries. Wait for enough deals before drawing conclusions, and remember a source can look good simply because it sends fewer, better-qualified enquiries.') }}</p>

<h2>{{ __('A short routine') }}</h2>
<ol>
    <li>{{ __('Once a week, read the stalled list and act on it.') }}</li>
    <li>{{ __('Once a month, compare the weighted forecast with what closed, and adjust stage probabilities.') }}</li>
    <li>{{ __('Once a quarter, look at win rate by source.') }}</li>
</ol>

<p>{{ __('The HizFlow') }} <a href="{{ route('site.platform') }}#crm">{{ __('pipeline report') }}</a> {{ __('shows each of these figures, with counts beside the numbers and a note that the weighted value is not a prediction.') }}</p>
@endsection
