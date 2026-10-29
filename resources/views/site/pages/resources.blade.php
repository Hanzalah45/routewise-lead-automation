@extends('layouts.site')
@section('title', 'Resources')
@section('description', 'Short, practical guides on speed to lead, lead scoring and signing webhooks.')

@section('content')
<section class="hero pb-4">
    <div class="container">
        <p class="eyebrow">Resources</p>
        <h1>Short guides, written to be useful on their own.</h1>
        <p class="lede mt-3">No gated downloads and no email wall.</p>
    </div>
</section>
<section class="section-tight">
    <div class="container">
        <div class="row g-4">
            @foreach($articles as $a)
                <div class="col-md-6 col-lg-4">
                    <article class="card-s">
                        <p class="fine mb-2">{{ $a['minutes'] }} min read</p>
                        <h2 class="fs-5"><a href="{{ route('site.article', $a['slug']) }}">{{ $a['title'] }}</a></h2>
                        <p>{{ $a['summary'] }}</p>
                    </article>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endsection
