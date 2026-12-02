@extends('docs.layout')
@section('title', $group['name'])
@section('description', $group['description'])

@section('content')
<p class="d-eyebrow">API Reference</p>
<div class="d-title">
    <h1>{{ $group['name'] }}</h1>
    <button type="button" class="d-copy-page" data-copy-page>Copy page</button>
</div>
<p class="d-lead">{{ $group['description'] }}</p>
<textarea hidden data-page-source>{{ $markdown }}</textarea>

@foreach ($group['operations'] as $o)
    <section class="d-op" id="{{ $o['id'] }}">
        <h2>{{ $o['summary'] }}</h2>
        <p class="d-endpoint"><span class="d-method m-{{ strtolower($o['method']) }}">{{ $o['method'] }}</span><code>{{ $o['path'] }}</code></p>
        @if ($o['description'])<p class="d-note">{{ $o['description'] }}</p>@endif
        <p class="d-badges">
            <span>{{ $o['token'] }}</span>
            @if ($o['permission'])<span>{{ $o['permission'] }}</span>@endif
            @if ($o['limit'])<span>{{ $o['limit'] }} requests a minute</span>@endif
        </p>

        @foreach (['path_params' => 'Path parameters', 'query_params' => 'Query parameters', 'body_params' => 'Body (JSON)'] as $key => $label)
            @if ($o[$key])
                <h3>{{ $label }}</h3>
                <dl class="d-fields">
                    @foreach ($o[$key] as $f)
                        <div>
                            <dt><code>{{ $f['name'] }}</code><span class="d-type">{{ $f['type'] }}{{ $f['nullable'] ? ' or null' : '' }}</span>@if ($f['required'])<span class="d-req">required</span>@endif</dt>
                            @if ($f['text'] || $f['enum'])
                                <dd>{{ $f['text'] }} @if ($f['enum'])<span class="d-enum">One of: @foreach ($f['enum'] as $value)<code>{{ $value }}</code>@endforeach</span>@endif</dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
            @endif
        @endforeach

        <h3>Request</h3>
        <div class="d-code" data-tabs>
            <div class="d-langs" role="tablist">
                @foreach (array_keys($o['examples']) as $language)
                    <button type="button" role="tab" data-lang="{{ $language }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $language }}</button>
                @endforeach
            </div>
            @foreach ($o['examples'] as $language => $code)
                <pre data-panel="{{ $language }}" @if(! $loop->first) hidden @endif><code>{{ $code }}</code></pre>
            @endforeach
        </div>

        <h3>Answer <span class="d-status">{{ $o['status'] }}</span></h3>
        <div class="d-code"><pre><code>{{ $o['response'] }}</code></pre></div>
        <p class="d-fine">The values are made up; the field names and types are the real ones.</p>

        <details class="d-errors">
            <summary>Errors this endpoint can answer</summary>
            <ul>
                @foreach ($o['errors'] as $code => $text)
                    <li><code>{{ $code }}</code> {{ $text }}</li>
                @endforeach
            </ul>
        </details>
    </section>
@endforeach
@endsection

@section('toc')
<h2>On this page</h2>
<ul>
    @foreach ($group['operations'] as $o)
        <li class="l2"><a href="#{{ $o['id'] }}">{{ $o['summary'] }}</a></li>
    @endforeach
</ul>
@endsection
