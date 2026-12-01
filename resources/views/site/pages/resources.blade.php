@extends('layouts.site')
@section('title', __('Resources'))
@section('description', __('Short, practical guides on speed to lead, enquiry scoring and signing webhooks. No gated downloads and no email wall.'))

@section('content')
@php($lead = $articles[0])
<section class="page-hero">
    <div class="wrap">
        <p class="label">{{ __('Resources') }}</p>
        <h1>{{ __('Guides written to be') }} <em>{{ __('useful on their own') }}</em></h1>
        <p class="lede">{{ __('No gated downloads and no email wall. A few short pieces on the problems HizFlow is built around.') }}</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <div class="feature-article">
            <div>
                <p class="label">{{ __('Start here · :minutes min read', ['minutes' => $lead['minutes']]) }}</p>
                <h2 class="mt-3"><a href="{{ route('site.article', $lead['slug']) }}">{{ __($lead['title']) }}</a></h2>
            </div>
            <div>
                <p class="lede">{{ __($lead['summary']) }}</p>
                <a class="link-arrow" href="{{ route('site.article', $lead['slug']) }}">{{ __('Read the guide') }}</a>
            </div>
        </div>
    </div>
</section>

<section class="section rule-top">
    <div class="wrap">
        <x-site.section-head no="01" title="{{ __('All guides') }}" />
        <ul class="index-list">
            @foreach($articles as $i => $a)
                <li>
                    <span class="mono muted">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                    <div><a href="{{ route('site.article', $a['slug']) }}">{{ __($a['title']) }}</a><p>{{ __($a['summary']) }}</p></div>
                    <span class="fine">{{ __(':minutes min', ['minutes' => $a['minutes']]) }}</span>
                </li>
            @endforeach
        </ul>
        <p class="fine mt-4">{{ __('This is the whole library today. We add a guide when we have something worth saying, not to fill a page.') }}</p>
    </div>
</section>
@endsection
