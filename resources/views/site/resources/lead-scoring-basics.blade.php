@extends('layouts.article')

@section('body')
<p>Enquiry scoring puts a number on how worth-a-fast-reply a new enquiry looks. You do not need a model to start; a handful of rules a salesperson agrees with is better than a black box nobody believes.</p>

<h2>Start with five signals</h2>
<ul>
    <li><strong>Role:</strong> a decision-maker title scores higher than a student.</li>
    <li><strong>Company:</strong> a named company beats a free-mail address and nothing else.</li>
    <li><strong>Message:</strong> words like "pricing", "quote" or "this week" show intent; "info" alone does not.</li>
    <li><strong>Completeness:</strong> a valid phone number and consent to be contacted.</li>
    <li><strong>Red flags:</strong> throwaway domains and spam phrases subtract points or hold the enquiry.</li>
</ul>

<h2>Keep the weights small and visible</h2>
<p>Use a few whole numbers, such as +20 for a decision-maker title and -30 for a throwaway domain. When someone asks "why is this enquiry cold?", you should be able to point at the rules that fired.</p>

<h2>Check that it works</h2>
<ol>
    <li>Take 30 past enquiries whose outcome you know.</li>
    <li>Score them and sort. Do the won deals sit near the top?</li>
    <li>Change one weight at a time and look again. Stop when you are chasing noise.</li>
</ol>

<h2>Be honest about limits</h2>
<p>With a few hundred enquiries, a score is a prioritisation aid, not a prediction. Use it to decide who is answered first, and let a person decide who is worth a call.</p>

<p>In HizFlow the rules, their points and a simulator are on one screen: <a href="{{ route('site.platform') }}#scoring">how scoring works</a>.</p>
@endsection
