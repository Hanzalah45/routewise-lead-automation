@extends('layouts.site')
@section('title', $meta['title'])
@section('description', $meta['description'])

@section('content')
<section class="section-tight">
    <div class="wrap prose">
        <h1>{{ __('Cookie preferences') }}</h1>
        <p>{{ __('HizFlow sets only the cookies it needs to work. There are no advertising, analytics or tracking cookies, so there is no cookie banner asking you to accept them and no choice to make.') }}</p>
        <table class="tbl mt-4">
            <thead><tr><th scope="col">{{ __('Cookie') }}</th><th scope="col">{{ __('Purpose') }}</th><th scope="col">{{ __('Lifetime') }}</th></tr></thead>
            <tbody>
                <tr><td class="mono">{{ \Illuminate\Support\Str::slug(config('app.name'), '_') }}_session</td><td>{{ __('Keeps you signed in and holds one-time messages.') }}</td><td>{{ __('Browser session (or the configured session lifetime)') }}</td></tr>
                <tr><td class="mono">{{ __('XSRF-TOKEN') }}</td><td>{{ __('Protects forms against requests made by other sites.') }}</td><td>{{ __('Browser session') }}</td></tr>
                <tr><td class="mono">{{ __('remember_web_*') }}</td><td>{{ __('Only if you tick "Keep me signed in".') }}</td><td>{{ __('Long-lived, until you sign out') }}</td></tr>
            </tbody>
        </table>
        <p class="mt-4">{{ __('If we ever add analytics or marketing tools, this page will change and a consent choice will appear first.') }}</p>
    </div>
</section>
@endsection
