@extends('layouts.shell')
@section('title', __('Integrations'))

@php
    $admin = auth()->user()->isAdmin();
    $tone = ['working' => 'bg-ok-soft text-ok', 'connected' => 'bg-ok-soft text-ok', 'setup' => 'bg-warn-soft text-warn', 'built' => 'bg-accent-soft text-accent', 'notbuilt' => 'bg-surface-3 text-ink-2'];
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $main = 'h-10 rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]';
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $mono = 'break-all rounded-lg bg-surface-2 px-3 py-2 text-[12.5px] text-ink';
    $readonly = 'Only admins and owners connect integrations.';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Integrations') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Connect HizFlow to the tools you already use. You do not need all of them: your website form is enough to start. Each card says what you get, how it stands right now, and the steps to connect it. Where a step needs someone technical, you can send them this page.') }}</p>
        <p class="mt-2 text-[14px]"><a href="{{ route('docs.page', 'connect-your-tools') }}" target="_blank" rel="noopener" class="font-medium text-accent underline">{{ __('Step-by-step guide to connecting your tools') }}</a></p>
    </header>

    <div class="shrink-0 border-t border-line">
        @foreach ($items as $i)
            <section id="{{ $i['key'] }}" class="border-b border-line px-5 py-6 last:border-0 md:px-8" aria-label="{{ $i['name'] }}">
                @php($p = $i['plain'])
                <div class="flex flex-wrap items-center gap-3">
                    <h2 class="text-[18px] font-semibold">{{ $p['title'] }}</h2>
                    <span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ ['ok' => 'bg-ok-soft text-ok', 'warn' => 'bg-warn-soft text-warn', 'neutral' => 'bg-surface-3 text-ink-2'][$p['status'][0]] }}">{{ $p['status'][1] }}</span>
                </div>
                <p class="mt-2 max-w-3xl text-[14px] text-ink-2"><b class="font-medium text-ink">{{ __('What you get:') }}</b> {{ $p['gives'] }}</p>
                <p class="mt-1.5 max-w-3xl text-[14px] text-ink-2"><b class="font-medium text-ink">{{ __('Right now:') }}</b> {{ $p['now'] }}</p>
                @if ($p['steps'] !== [])
                    <p class="mt-3 text-[13px] font-medium text-ink">{{ __('How to connect it') }}</p>
                    <ol class="mt-1 grid max-w-3xl list-decimal gap-1.5 ps-5 text-[13.5px] text-ink-2">@foreach ($p['steps'] as $step)<li>{{ $step }}</li>@endforeach</ol>
                @endif
                @if ($p['skip'])<p class="mt-3 max-w-3xl text-[13px] text-ink-3">{{ $p['skip'] }}</p>@endif
                @if ($p['link'])<p class="mt-3"><a href="{{ $p['link'][0] }}" class="{{ $btn }}">{{ $p['link'][1] }}</a></p>@endif

                <details class="mt-3 max-w-3xl" @if ($i['key'] === 'whatsapp' && $errors->any()) open @endif>
                    <summary class="cursor-pointer text-[13.5px] font-medium text-accent">{{ __('Technical details, for whoever sets this up') }}</summary>
                    <p class="mt-2 text-[13px] text-ink-3">Technical name: {{ $i['name'] }} · {{ $labels[$i['state']] }}</p>
                    <p class="mt-2 text-[13px] text-ink-2">{{ $i['summary'] }}</p>
                    @if ($i['facts'])
                        <dl class="mt-3 grid gap-x-6 gap-y-1.5 text-[13px] sm:grid-cols-[180px_1fr]">@foreach ($i['facts'] as $k => $v)<dt class="text-ink-3">{{ $k }}</dt><dd class="min-w-0 break-words text-ink">{{ $v }}</dd>@endforeach</dl>
                    @endif
                    <p class="mt-3 text-[13px] font-medium text-ink">{{ __('What you need') }}</p>
                    <ul class="mt-1 grid list-disc gap-1 ps-5 text-[13px] text-ink-2">@foreach ($i['needs'] as $n)<li>{{ $n }}</li>@endforeach</ul>
                </details>

                @if ($i['key'] === 'mail')
                    <div class="mt-5 max-w-3xl border-t border-line pt-5">
                        @if ($admin)
                            <form method="post" action="{{ route('integrations.email.test') }}" class="flex flex-wrap items-center gap-3">@csrf
                                <button type="submit" class="{{ $btn }}">{{ __('Send me a test email') }}</button>
                                <span class="text-[12.5px] text-ink-3">It goes to {{ auth()->user()->email }}. Check your inbox, and your spam folder.</span>
                            </form>
                        @else
                            <p class="text-[13px] text-ink-3">{{ $readonly }}</p>
                        @endif
                    </div>
                @endif

                @if ($i['key'] === 'mailbox')
                    <div class="mt-5 max-w-3xl border-t border-line pt-5">
                        @if ($admin)
                            <form method="post" action="{{ route('integrations.inbound.connect') }}" autocomplete="off" novalidate class="grid max-w-xl gap-4">@csrf
                                <x-ui.f-input name="secret" id="ib-secret" label="{{ __('Signing secret') }}" type="password" required minlength="16" maxlength="200" autocomplete="new-password" hint="{{ __('A password only you and your sender know. It proves an email really came from you. At least 16 characters, stored encrypted, never shown again. Use the same value in your mail service.') }}"/>
                                <div><button type="submit" class="{{ $main }}">{{ $inboundUrl ? 'Replace secret' : 'Save and show the address' }}</button></div>
                            </form>
                            @if ($inboundUrl)
                                <p class="mt-5 text-[13px] text-ink-2"><b>{{ __('For developers:') }}</b> {{ __('post each customer email here as JSON (') }}<span class="clock">{{ __('from, subject, text, message_id') }}</span>{{ __('), signed with the header') }} <span class="clock">{{ __('X-Routewise-Signature: sha256=HMAC-SHA256 of the raw body') }}</span>:</p>
                                <p id="inbound-url" class="{{ $mono }} mt-2">{{ $inboundUrl }}</p>
                                <p class="mt-4 text-[13px] text-ink-2"><b>{{ __('Emails you write yourself:') }}</b> if the mail service passes on mail sent to one of your own addresses (for example log@yourcompany.com), copy that address (BCC) on any email you send to a customer from your own mailbox. HizFlow saves it on that customer's page as an email from you, and the first one counts as first contact. The developer adds the fields <span class="clock">{{ __('to') }}</span> {{ __('and') }} <span class="clock">{{ __('cc') }}</span> to the post. Mail from a team member's address is treated as a message to the customer; everything else is treated as a message from a customer.</p>
                                <div class="mt-2"><x-ui.confirm-delete :action="route('integrations.inbound.disconnect')" message="{{ __('This address stops accepting mail.') }}" label="{{ __('Remove') }}" confirm="{{ __('Yes, remove') }}"/></div>
                            @endif
                        @else
                            <p class="text-[13px] text-ink-3">{{ $readonly }}</p>
                        @endif
                    </div>
                @endif

                @if ($i['key'] === 'slack')
                    <div class="mt-5 max-w-3xl border-t border-line pt-5">
                        @if ($admin)
                            <form method="post" action="{{ route('integrations.slack.connect') }}" autocomplete="off" novalidate class="grid max-w-xl gap-4">@csrf
                                <x-ui.f-input name="webhook" id="sl-url" label="{{ __('Slack address for alerts') }}" type="password" required maxlength="500" autocomplete="new-password" hint="{{ __('Copy it from Slack (Incoming Webhooks). It works like a password, so it is stored encrypted and never shown again.') }}"/>
                                <div><button type="submit" class="{{ $main }}">{{ $i['state'] === 'connected' ? 'Replace Slack address' : 'Save Slack address' }}</button></div>
                            </form>
                            @if ($i['state'] === 'connected')
                                <div class="mt-3 flex flex-wrap items-start gap-2">
                                    <form method="post" action="{{ route('integrations.slack.test') }}">@csrf<button type="submit" class="{{ $btn }}">{{ __('Send a test message') }}</button></form>
                                    <x-ui.confirm-delete :action="route('integrations.slack.disconnect')" message="{{ __('Slack alerts will be marked skipped.') }}" label="{{ __('Remove') }}" confirm="{{ __('Yes, remove') }}"/>
                                </div>
                            @endif
                        @else
                            <p class="text-[13px] text-ink-3">{{ $readonly }}</p>
                        @endif
                    </div>
                @endif

                @if ($i['key'] === 'zoom')
                    <div class="mt-5 max-w-3xl border-t border-line pt-5">
                        @if ($admin)
                            <form method="post" action="{{ route('integrations.zoom.connect') }}" autocomplete="off" novalidate class="grid gap-4 sm:grid-cols-2">@csrf
                                <x-ui.f-input name="secret_token" id="zm-secret" label="{{ __('Secret Token from your Zoom app') }}" type="password" required minlength="10" maxlength="200" autocomplete="new-password" hint="{{ __('Stored encrypted. It is never shown again.') }}"/>
                                <x-ui.f-input name="webhook_account_id" id="zm-account" label="{{ __('Zoom account ID') }}" minlength="5" maxlength="60" pattern="[A-Za-z0-9_\-]+" hint="{{ __('If set, events from any other Zoom account are refused.') }}"/>
                                <div class="sm:col-span-2"><button type="submit" class="{{ $main }}">{{ $i['state'] === 'connected' ? 'Replace secret' : 'Save and show the address' }}</button></div>
                            </form>
                            @if ($zoomUrl)
                                <p class="mt-5 text-[13px] text-ink-2">{{ __('Paste this address into your Zoom app as the event notification URL:') }}</p>
                                <p class="{{ $mono }} mt-2">{{ $zoomUrl }}</p>
                                <div class="mt-2"><x-ui.confirm-delete :action="route('integrations.zoom.disconnect')" message="{{ __('This address stops working and no more calls are recorded.') }}" label="{{ __('Disconnect') }}" confirm="{{ __('Yes, disconnect') }}"/></div>
                            @endif

                            <h3 class="{{ $h }} mt-8">{{ __('Call history and recordings (Server-to-Server OAuth app)') }}</h3>
                            <p class="mt-2 text-[13px] text-ink-2">{{ __('Optional. Lets HizFlow read call history to fill in missed events and play recordings for managers. Create a Server-to-Server OAuth app in the Zoom App Marketplace and copy its three values.') }}</p>
                            <form method="post" action="{{ route('integrations.zoom.api') }}" autocomplete="off" novalidate class="mt-4 grid gap-4 sm:grid-cols-3">@csrf
                                <x-ui.f-input name="account_id" id="zm-acc" label="{{ __('Account ID') }}" required minlength="5" maxlength="60" pattern="[A-Za-z0-9_\-]+" :value="\App\Services\Calls\ZoomConnection::accountId()"/>
                                <x-ui.f-input name="client_id" id="zm-cid" label="{{ __('Client ID') }}" required minlength="5" maxlength="80" pattern="[A-Za-z0-9_\-]+" :value="\App\Services\Calls\ZoomConnection::clientId()"/>
                                <x-ui.f-input name="client_secret" id="zm-cs" label="{{ __('Client secret') }}" type="password" required minlength="10" maxlength="200" autocomplete="new-password" hint="{{ __('Stored encrypted. Never shown again.') }}"/>
                                <div class="sm:col-span-3"><button type="submit" class="{{ $main }}">{{ \App\Services\Calls\ZoomConnection::hasApi() ? 'Replace API credentials' : 'Save API credentials' }}</button></div>
                            </form>
                            @if (\App\Services\Calls\ZoomConnection::hasApi())
                                <div class="mt-3 flex flex-wrap items-start gap-2">
                                    <form method="post" action="{{ route('integrations.zoom.check') }}">@csrf<button type="submit" class="{{ $btn }}">{{ __('Check with Zoom') }}</button></form>
                                    <form method="post" action="{{ route('integrations.zoom.sync') }}">@csrf<button type="submit" class="{{ $btn }}">{{ __('Read the last 7 days now') }}</button></form>
                                    <x-ui.confirm-delete :action="route('integrations.zoom.api.remove')" message="{{ __('History and recordings stop working. Incoming Zoom events keep working.') }}" label="{{ __('Remove API credentials') }}" confirm="{{ __('Yes, remove') }}"/>
                                </div>
                            @endif
                        @else
                            <p class="text-[13px] text-ink-3">{{ $readonly }}</p>
                        @endif
                    </div>
                @endif

                @if ($i['key'] === 'whatsapp')
                    <div class="mt-5 max-w-3xl border-t border-line pt-5">
                        @if ($admin)
                            <form method="post" action="{{ route('integrations.whatsapp.connect') }}" autocomplete="off" novalidate class="grid gap-4 sm:grid-cols-2">@csrf
                                <x-ui.f-input name="phone_number_id" id="wa-id" label="{{ __('Phone number ID') }}" required inputmode="numeric" minlength="5" maxlength="30" pattern="[0-9]+" hint="{{ __('Digits only, from Meta\'s WhatsApp setup page.') }}"/>
                                <x-ui.f-input name="token" id="wa-token" label="{{ __('Access token') }}" type="password" required minlength="20" maxlength="700" autocomplete="new-password" hint="{{ __('Stored encrypted. It is never shown again.') }}"/>
                                <x-ui.f-input name="template" id="wa-template" label="{{ __('First-message template name') }}" maxlength="512" pattern="[a-z0-9_]+" hint="{{ __('Lowercase letters, digits and underscores only.') }}"/>
                                <x-ui.f-input name="language" id="wa-lang" label="{{ __('Template language') }}" maxlength="5" placeholder="{{ __('en_US') }}" hint="{{ __('The code Meta shows for the template, like en or en_US.') }}"/>
                                <div class="sm:col-span-2"><button type="submit" class="{{ $main }}">{{ $i['state'] === 'connected' ? 'Replace credentials' : 'Save credentials' }}</button></div>
                            </form>
                            @if ($i['state'] === 'connected')<form method="post" action="{{ route('integrations.whatsapp.check') }}" class="mt-3">@csrf<button type="submit" class="{{ $btn }}">{{ __('Check with Meta') }}</button></form>@endif
                            @if ($i['state'] === 'connected')<div class="mt-3"><x-ui.confirm-delete :action="route('integrations.whatsapp.disconnect')" message="{{ __('Messages will only be recorded, not sent.') }}" label="{{ __('Disconnect') }}" confirm="{{ __('Yes, disconnect') }}"/></div>@endif

                            @php($alertTemplate = \App\Services\Messaging\WhatsAppConnection::alertTemplate())
                            <div class="mt-6 border-t border-line pt-5">
                                <h3 class="text-[13.5px] font-semibold">{{ __('WhatsApp alerts to your own team') }}</h3>
                                <p class="mt-1 text-[13px] text-ink-3">{{ __('Optional. Lets HizFlow also tell your own team on WhatsApp when a lead arrives. Each person has to agree first (you tick that on their Lead owners page), and you choose the steps on the Alerts page. WhatsApp only lets a business start a conversation with a message that Meta has approved, so you need to create one such message in Meta first. In Meta, make a new template of the type') }} <b class="font-medium text-ink-2">{{ __('Utility') }}</b>{{ __(', in the language you choose below, with exactly this text, and wait for approval:') }}</p>
                                <div class="mt-2 flex flex-wrap items-center gap-3" x-data="copyBtn" data-target="wa-alert-text"><p id="wa-alert-text" class="{{ $mono }} min-w-0 flex-1 break-words">{{ \App\Services\Messaging\WhatsAppConnection::ALERT_TEMPLATE_TEXT }}</p><button type="button" @click="copy" class="{{ $btn ?? 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 hover:bg-surface-3' }}" x-text="label">{{ __('Copy') }}</button></div>
                                <p class="mt-2 text-[12.5px] text-ink-3">@{{1}} is the person's first name and @{{2}} is the alert. Meta bills each alert to your own WhatsApp Business account, and HizFlow adds nothing. Nobody gets more than 20 a day.</p>
                                <form method="post" action="{{ route('integrations.whatsapp.alert') }}" autocomplete="off" novalidate class="mt-4 grid gap-4 sm:grid-cols-2">@csrf
                                    <x-ui.f-input name="alert_template" id="wa-alert-template" label="{{ __('Alert template name') }}" maxlength="512" pattern="[a-z0-9_]+" :value="$alertTemplate['name'] ?? ''" hint="{{ __('The name Meta shows once it is approved. Leave empty to switch WhatsApp alerts off.') }}"/>
                                    <x-ui.f-input name="alert_language" id="wa-alert-lang" label="{{ __('Alert template language') }}" maxlength="5" placeholder="{{ __('en_US') }}" :value="$alertTemplate['language'] ?? ''" hint="{{ __('The code Meta shows, like en or en_US.') }}"/>
                                    <div class="sm:col-span-2"><button type="submit" class="{{ $main }}">{{ __('Save alert template') }}</button></div>
                                </form>
                            </div>
                            <p class="mt-4 text-[13px] text-ink-3">{{ __('Webhook address for Meta\'s app settings:') }}</p>
                            <p class="{{ $mono }} mt-1.5">{{ $webhookUrl }}</p>
                        @else
                            <p class="text-[13px] text-ink-3">{{ $readonly }}</p>
                        @endif
                    </div>
                @endif
            </section>
        @endforeach

        @include('integrations.own-accounts')
    </div>
</div>
@endsection
