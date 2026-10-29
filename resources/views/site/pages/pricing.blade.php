@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
@php($signup = config('routewise.signup_enabled') && ! config('routewise.public_demo'))
<section class="hero pb-4">
    <div class="container">
        <p class="eyebrow">Pricing</p>
        <h1>Free to try. Paid plans are not open yet.</h1>
        <p class="lede mt-3">We would rather say that than show prices for something you cannot buy. When paid plans exist, their prices appear here first, and nothing is charged without your explicit consent.</p>
    </div>
</section>

<section class="section-tight">
    <div class="container">
        <div class="row g-4">
            @foreach(config('site.plans') as $plan)
                <div class="col-lg-6">
                    <div class="plan {{ $plan['available'] ? 'featured' : '' }}">
                        <h2 class="fs-4">{{ $plan['name'] }}</h2>
                        <div class="price">{{ $plan['price'] ?? 'Not announced yet' }}</div>
                        <p class="fine">{{ $plan['note'] }}</p>
                        <ul>
                            @foreach($plan['features'] as $feature)<li>{{ $feature }}</li>@endforeach
                        </ul>
                        @if($plan['available'] && $signup)
                            <a class="btn btn-ink btn-lg" href="{{ route('register') }}">{{ $plan['cta'] }}</a>
                        @else
                            <a class="btn btn-line btn-lg" href="{{ route('site.contact', ['interest' => $plan['available'] ? 'demo' : 'paid_plans']) }}">{{ $plan['available'] ? 'Book a demo' : $plan['cta'] }}</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="section band-paper">
    <div class="container">
        <h2 class="mb-4">Questions people ask</h2>
        <div class="row g-4">
            <div class="col-md-6"><h3>Do I need a card for the trial?</h3><p>No. We do not ask for one and have no way to charge you.</p></div>
            <div class="col-md-6"><h3>What happens after 14 days?</h3><p>The workspace becomes read-only. You can still see your leads and manage your account. Nothing is deleted.</p></div>
            <div class="col-md-6"><h3>Can I get my data out?</h3><p>There is no export button yet. Email us and we will send it. This is listed as unfinished on the <a href="{{ route('site.features') }}">features</a> page.</p></div>
            <div class="col-md-6"><h3>Is there a contract?</h3><p>There is nothing to sign: no paid plan exists. Our <a href="{{ route('site.terms') }}">draft terms</a> cover the trial.</p></div>
        </div>
    </div>
</section>
@endsection
