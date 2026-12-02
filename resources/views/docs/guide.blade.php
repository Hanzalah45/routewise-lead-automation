@extends('docs.layout')
@section('title', $title)
@section('description', $summary)

@section('content')
<p class="d-eyebrow">{{ $group }}</p>
<div class="d-title">
    <h1>{{ $title }}</h1>
    <button type="button" class="d-copy-page" data-copy-page>Copy page</button>
</div>
<p class="d-lead">{{ $summary }}</p>
<textarea hidden data-page-source>{{ $markdown }}</textarea>
<article class="d-prose">{!! $html !!}</article>

<nav class="d-pager" aria-label="More pages">
    @if ($previous)<a href="{{ route('docs.page', $previous['slug']) }}"><span>Previous</span>{{ $previous['title'] }}</a>@else<span></span>@endif
    @if ($next)<a class="next" href="{{ route('docs.page', $next['slug']) }}"><span>Next</span>{{ $next['title'] }}</a>@else<a class="next" href="{{ route('docs.reference') }}"><span>Next</span>API Reference</a>@endif
</nav>
@endsection

@section('toc')
@if ($toc)
    <h2>On this page</h2>
    <ul>
        @foreach ($toc as $h)
            <li class="l{{ $h['level'] }}"><a href="#{{ $h['id'] }}">{{ $h['text'] }}</a></li>
        @endforeach
    </ul>
@endif
@endsection
