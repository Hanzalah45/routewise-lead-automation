@extends('layouts.article')

@section('body')
<p>Routing decides who gets a new lead. It sounds minor until two reps both call the same person, or the best lead waits in a queue nobody is watching. There are three common ways to decide, and each one fails in a predictable way.</p>

<h2>Round robin</h2>
<p>Leads go to the next person in a rotation. It is simple and feels fair.</p>
<ul>
    <li><strong>Gets wrong:</strong> it ignores who is away, who is already busy, and who actually knows the market. A lead for Germany can land with someone who covers North America.</li>
    <li><strong>Use it when:</strong> everyone on the team is interchangeable and available during the same hours.</li>
</ul>

<h2>By region or segment</h2>
<p>Each person owns places or kinds of customer, for example a country list or "small business" versus "enterprise".</p>
<ul>
    <li><strong>Gets wrong:</strong> uneven demand. One owner can be flooded while another has nothing, and a lead from an uncovered country has nowhere to go.</li>
    <li><strong>Use it when:</strong> knowing the language, market or product line clearly matters for the first reply.</li>
</ul>

<h2>By capacity</h2>
<p>Each person declares how many new leads they can take a day, and routing stops sending leads to someone who is full.</p>
<ul>
    <li><strong>Gets wrong:</strong> on its own it ignores fit. It protects people from overload, not customers from a poor match.</li>
</ul>

<h2>Combine them, in an order you can explain</h2>
<ol>
    <li>Narrow to the people who cover the lead's region, then its segment.</li>
    <li>Among them, pick the one with the most room left today.</li>
    <li>If nobody fits, use a named fallback owner rather than leaving the lead unassigned.</li>
    <li>If the first person misses the reply deadline, move the lead to the next best owner and tell a manager.</li>
</ol>
<p>The last step matters most. Routing is a guess made in the first second; a deadline is what corrects a bad guess.</p>

<h2>Check it</h2>
<p>After two weeks, list leads by owner and by time to first reply. If one owner's leads wait much longer than another's, the problem is usually the rule, not the person.</p>

<p>Routewise routes in this order (region, segment, remaining capacity, then reassignment on a missed deadline). See <a href="{{ route('site.platform') }}#routing">how routing and the response clock work</a> or the <a href="{{ route('site.solutions') }}#real-estate">real-estate scenario</a>.</p>
@endsection
