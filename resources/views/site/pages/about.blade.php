@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="hero pb-4">
    <div class="container">
        <p class="eyebrow">About</p>
        <h1>Small, honest software for a narrow job.</h1>
        <p class="lede mt-3">Routewise is built by {{ config('site.company') }}. It does one job: get each new lead to the right person quickly, and make the speed visible.</p>
    </div>
</section>

<section class="section-tight">
    <div class="container prose">
        <h2>Principles</h2>
        <ul>
            <li><strong>Explain every decision.</strong> A score, a route or a held lead always comes with its reason.</li>
            <li><strong>Label what is simulated.</strong> If something has only been tested with fake responses, the product and this site say so.</li>
            <li><strong>No invented proof.</strong> There are no logos, testimonials, ratings or statistics on this site because we do not have any we could stand behind.</li>
            <li><strong>Keep customers apart.</strong> Isolation is a tested rule of the data layer, not a promise in a policy.</li>
            <li><strong>Ask before charging.</strong> Nothing is billed without explicit consent.</li>
        </ul>
        <h2>Where it stands</h2>
        <p>Routewise is early. It is a working product with a free trial, a public demo and an automated test suite. It is not yet proven by a roster of paying customers, and we would rather you hear that from us.</p>
        <p><a class="btn btn-ink" href="{{ route('site.contact') }}">Talk to us</a></p>
    </div>
</section>
@endsection
