@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@php
    $product = config('app.name');
    $L = fn (string $k) => \App\Site\LegalFacts::html($k);
    $extra = (array) config('site.subprocessors', []);
@endphp

@section('content')
@include('site.partials.draft-banner')
<section class="section-tight">
    <div class="wrap prose">
        <h1 class="fs-1">{{ __('Sub-processors') }}</h1>
        <p>{!! __('These are the companies that handle businesses\' data on behalf of :product. They are bound to terms no weaker than our', ['product' => $product]) !!} <a href="{{ route('site.dpa') }}">{{ __('data processing terms') }}</a>{{ __('. We tell customers by email at least 30 days before adding or replacing one.') }}</p>

        <div class="table-wrap">
            <table>
                <thead><tr><th>{{ __('Company') }}</th><th>{{ __('What it does for us') }}</th><th>{{ __('Data it can see') }}</th><th>{{ __('Where') }}</th></tr></thead>
                <tbody>
                    <tr>
                        <td>{!! $L('hosting') !!}</td>
                        <td>{{ __('Runs the application and stores the data') }}</td>
                        <td>{{ __('Everything a workspace stores, encrypted in transit') }}</td>
                        <td>{!! $L('hosting_country') !!}</td>
                    </tr>
                    <tr>
                        <td>{!! $L('mail_provider') !!}</td>
                        <td>{{ __('Sends sign-in, alert and booking emails') }}</td>
                        <td>{{ __('Recipient address and the text of the email') }}</td>
                        <td>{{ __('See their own page') }}</td>
                    </tr>
                    @foreach ($extra as $p)
                        <tr>
                            <td>{{ $p['name'] ?? '' }}</td><td>{{ $p['purpose'] ?? '' }}</td><td>{{ $p['data'] ?? '' }}</td><td>{{ $p['location'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <p>{{ __('Services a customer connects themselves (WhatsApp, Zoom, Slack, a CRM, a calendar, their own AI key) are the customer\'s own providers, not ours, and are not listed here.') }}</p>
        <p>{{ __('List last updated') }}: {{ config('site.legal_updated') }}. <a href="{{ route('site.dpa.download') }}">{{ __('Download the data processing terms') }}</a>.</p>
    </div>
</section>
@endsection
