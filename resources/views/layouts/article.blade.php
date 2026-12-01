@extends('layouts.site')
@section('title', __($article['title']))
@section('description', __($article['summary']))

@section('head')
<script type="application/ld+json">{!! \App\Site\StructuredData::article($article) !!}</script>
@endsection

@section('content')
<article class="section-tight">
    <div class="wrap prose">
        <p class="label"><a href="{{ route('site.resources') }}">{{ __('Resources') }}</a></p>
        <h1 class="fs-1">{{ __($article['title']) }}</h1>
        <p class="fine">{{ __(':minutes min read', ['minutes' => $article['minutes']]) }}</p>
        @yield('body')
        <hr class="my-5">
        <p>{{ __('Want to try this on your own leads?') }} <a href="{{ route('site.pricing') }}">{{ __('See how the free trial works') }}</a>.</p>
    </div>
</article>
@endsection
