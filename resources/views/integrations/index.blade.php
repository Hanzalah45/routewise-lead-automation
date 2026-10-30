@extends('layouts.app')
@section('title', 'Integrations')

@section('content')
@php($admin = auth()->user()->isAdmin())
<x-page-head title="Integrations" sub="What each connection really is. A card says Connected only when credentials are stored, and it says whether the connection was ever proven against the provider."/>

<div class="d-grid gap-3">
@foreach($items as $i)
    <section class="panel" id="{{ $i['key'] }}">
        <div class="panel-head">
            <h2>{{ $i['name'] }}</h2>
            <span class="tag {{ ['working' => 'ok', 'connected' => 'ok', 'setup' => 'warn', 'built' => 'info', 'notbuilt' => ''][$i['state']] }}">{{ $labels[$i['state']] }}</span>
        </div>
        <div class="panel-body">
            <p class="mb-3">{{ $i['summary'] }}</p>
            @if($i['facts'])
                <dl class="kv mb-3">@foreach($i['facts'] as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach</dl>
            @endif
            <details @if($i['key'] === 'whatsapp' && $errors->any()) open @endif>
                <summary class="fs-sm fw-medium">What you need</summary>
                <ul class="fs-sm mt-2 mb-0">@foreach($i['needs'] as $n)<li>{{ $n }}</li>@endforeach</ul>
            </details>

            @if($i['key'] === 'mailbox')
                <div class="mt-3 pt-3 border-top">
                    @if($admin)
                        <form method="post" action="{{ route('integrations.inbound.connect') }}" class="row g-2" autocomplete="off" novalidate>
                            @csrf
                            <div class="col-md-8"><label class="form-label fs-sm" for="ib-secret">Signing secret (you choose it, at least 16 characters)</label><input class="form-control form-control-sm @error('secret') is-invalid @enderror" id="ib-secret" name="secret" type="password" autocomplete="new-password" required>@error('secret')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">Stored encrypted. Put the same value into your mail service or automation. Never shown again.</div></div>
                            <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">{{ $inboundUrl ? 'Replace secret' : 'Save and show the address' }}</button></div>
                        </form>
                        @if($inboundUrl)
                            <p class="fs-sm mt-3 mb-1">Post each customer email here as JSON (<span class="mono">from, subject, text, message_id</span>), signed with header <span class="mono">X-Routewise-Signature: sha256=HMAC-SHA256 of the raw body</span>:</p>
                            <p class="mono fs-sm mb-2" style="word-break:break-all" id="inbound-url">{{ $inboundUrl }}</p>
                            <form method="post" action="{{ route('integrations.inbound.disconnect') }}" data-confirm="This address stops accepting mail." data-confirm-title="Remove the inbound address?" data-confirm-ok="Remove">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Remove</button></form>
                        @endif
                    @else
                        <p class="fs-sm text-muted-2 mb-0">Only admins and owners connect integrations.</p>
                    @endif
                </div>
            @endif

            @if($i['key'] === 'slack')
                <div class="mt-3 pt-3 border-top">
                    @if($admin)
                        <form method="post" action="{{ route('integrations.slack.connect') }}" class="row g-2" autocomplete="off" novalidate>
                            @csrf
                            <div class="col-md-9"><label class="form-label fs-sm" for="sl-url">Slack incoming webhook address</label><input class="form-control form-control-sm @error('webhook') is-invalid @enderror" id="sl-url" name="webhook" type="password" autocomplete="new-password" required>@error('webhook')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">Stored encrypted. The address is a secret and is never shown again.</div></div>
                            <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">{{ $i['state'] === 'connected' ? 'Replace webhook' : 'Save webhook' }}</button></div>
                        </form>
                        @if($i['state'] === 'connected')
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <form method="post" action="{{ route('integrations.slack.test') }}">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">Send a test message</button></form>
                                <form method="post" action="{{ route('integrations.slack.disconnect') }}" data-confirm="Slack alerts will be marked skipped." data-confirm-title="Remove the Slack webhook?" data-confirm-ok="Remove">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Remove</button></form>
                            </div>
                        @endif
                    @else
                        <p class="fs-sm text-muted-2 mb-0">Only admins and owners connect integrations.</p>
                    @endif
                </div>
            @endif

            @if($i['key'] === 'zoom')
                <div class="mt-3 pt-3 border-top">
                    @if($admin)
                        <form method="post" action="{{ route('integrations.zoom.connect') }}" class="row g-2" autocomplete="off" novalidate>
                            @csrf
                            <div class="col-md-6"><label class="form-label fs-sm" for="zm-secret">Secret Token from your Zoom app</label><input class="form-control form-control-sm @error('secret_token') is-invalid @enderror" id="zm-secret" name="secret_token" type="password" autocomplete="new-password" required>@error('secret_token')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">Stored encrypted. It is never shown again.</div></div>
                            <div class="col-md-6"><label class="form-label fs-sm" for="zm-account">Zoom account ID (optional)</label><input class="form-control form-control-sm @error('account_id') is-invalid @enderror" id="zm-account" name="account_id" value="{{ old('account_id') }}">@error('account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">If set, events from any other Zoom account are refused.</div></div>
                            <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">{{ $i['state'] === 'connected' ? 'Replace secret' : 'Save and show the address' }}</button></div>
                        </form>
                        @if($zoomUrl)
                            <p class="fs-sm mt-3 mb-1">Event notification endpoint URL for the Zoom app:</p>
                            <p class="mono fs-sm mb-2" style="word-break:break-all">{{ $zoomUrl }}</p>
                            <form method="post" action="{{ route('integrations.zoom.disconnect') }}" data-confirm="This address stops working and no more calls are recorded." data-confirm-title="Disconnect Zoom?" data-confirm-ok="Disconnect">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Disconnect</button></form>
                        @endif

                        <hr>
                        <h3 class="fs-6">Call history and recordings (Server-to-Server OAuth app)</h3>
                        <p class="fs-sm text-muted-2">Optional. Lets Routewise read call history to fill in missed events and play recordings for managers. Create a Server-to-Server OAuth app in the Zoom App Marketplace and copy its three values.</p>
                        <form method="post" action="{{ route('integrations.zoom.api') }}" class="row g-2" autocomplete="off" novalidate>
                            @csrf
                            <div class="col-md-4"><label class="form-label fs-sm" for="zm-acc">Account ID</label><input class="form-control form-control-sm @error('account_id') is-invalid @enderror" id="zm-acc" name="account_id" value="{{ old('account_id', \App\Services\Calls\ZoomConnection::accountId()) }}" required>@error('account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            <div class="col-md-4"><label class="form-label fs-sm" for="zm-cid">Client ID</label><input class="form-control form-control-sm @error('client_id') is-invalid @enderror" id="zm-cid" name="client_id" value="{{ old('client_id', \App\Services\Calls\ZoomConnection::clientId()) }}" required>@error('client_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            <div class="col-md-4"><label class="form-label fs-sm" for="zm-cs">Client secret</label><input class="form-control form-control-sm @error('client_secret') is-invalid @enderror" id="zm-cs" name="client_secret" type="password" autocomplete="new-password" required>@error('client_secret')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">Stored encrypted. Never shown again.</div></div>
                            <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">{{ \App\Services\Calls\ZoomConnection::hasApi() ? 'Replace API credentials' : 'Save API credentials' }}</button></div>
                        </form>
                        @if(\App\Services\Calls\ZoomConnection::hasApi())
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <form method="post" action="{{ route('integrations.zoom.check') }}">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">Check with Zoom</button></form>
                                <form method="post" action="{{ route('integrations.zoom.sync') }}">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">Read the last 7 days now</button></form>
                                <form method="post" action="{{ route('integrations.zoom.api.remove') }}" data-confirm="History and recordings stop working. Webhook events keep working." data-confirm-title="Remove API credentials?" data-confirm-ok="Remove">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Remove API credentials</button></form>
                            </div>
                        @endif
                    @else
                        <p class="fs-sm text-muted-2 mb-0">Only admins and owners connect integrations.</p>
                    @endif
                </div>
            @endif            @if($i['key'] === 'whatsapp')
                <div class="mt-3 pt-3 border-top">
                    @if($admin)
                        <form method="post" action="{{ route('integrations.whatsapp.connect') }}" class="row g-2" autocomplete="off" novalidate>
                            @csrf
                            <div class="col-md-6"><label class="form-label fs-sm" for="wa-id">Phone number ID</label><input class="form-control form-control-sm @error('phone_number_id') is-invalid @enderror" id="wa-id" name="phone_number_id" inputmode="numeric" value="{{ old('phone_number_id') }}" required>@error('phone_number_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            <div class="col-md-6"><label class="form-label fs-sm" for="wa-token">Access token</label><input class="form-control form-control-sm @error('token') is-invalid @enderror" id="wa-token" name="token" type="password" autocomplete="new-password" required>@error('token')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">Stored encrypted. It is never shown again.</div></div>
                            <div class="col-md-6"><label class="form-label fs-sm" for="wa-template">First-message template name (optional)</label><input class="form-control form-control-sm @error('template') is-invalid @enderror" id="wa-template" name="template" value="{{ old('template') }}">@error('template')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            <div class="col-md-6"><label class="form-label fs-sm" for="wa-lang">Template language</label><input class="form-control form-control-sm @error('language') is-invalid @enderror" id="wa-lang" name="language" placeholder="en" value="{{ old('language') }}">@error('language')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                            <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">{{ $i['state'] === 'connected' ? 'Replace credentials' : 'Save credentials' }}</button></div>
                        </form>
                        @if($i['state'] === 'connected')
                            <form method="post" action="{{ route('integrations.whatsapp.disconnect') }}" class="mt-2" data-confirm="Messages will only be recorded, not sent." data-confirm-title="Disconnect WhatsApp?" data-confirm-ok="Disconnect">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Disconnect</button></form>
                        @endif
                        <p class="fs-sm text-muted-2 mt-3 mb-0">Webhook address for Meta's app settings: <span class="mono">{{ $webhookUrl }}</span></p>
                    @else
                        <p class="fs-sm text-muted-2 mb-0">Only admins and owners connect integrations.</p>
                    @endif
                </div>
            @endif
        </div>
    </section>
@endforeach
</div>
@endsection
