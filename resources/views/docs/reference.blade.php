@extends('docs.layout')
@section('title', 'API Reference')
@section('description', 'Every endpoint of the API, with its fields and examples.')

@section('content')
<p class="d-eyebrow">API Reference</p>
<div class="d-title"><h1>Overview</h1></div>
<p class="d-lead">Every endpoint, with its fields, a request in four languages and the shape of the answer.</p>
<div class="d-prose">
    <p>Base URL</p>
    <div class="d-code"><pre><code>{{ $base }}</code></pre></div>
    <p>Send <code>Authorization: Bearer hz_your_token</code> with every request (<a href="{{ route('docs.page', 'authentication') }}">Authentication</a>). The same description is available as <a href="{{ url('/api/openapi.json') }}">openapi.json</a> for Postman, Insomnia or a code generator, and <a href="{{ route('api-docs') }}">Try it live</a> sends real requests from your browser.</p>
</div>
<div class="d-cards">
    @foreach ($groups as $g)
        <a href="{{ route('docs.group', $g['slug']) }}"><strong>{{ $g['name'] }}</strong><span>{{ $g['description'] }}</span><em>{{ count($g['operations']) }} {{ \Illuminate\Support\Str::plural('endpoint', count($g['operations'])) }}</em></a>
    @endforeach
</div>
@endsection
