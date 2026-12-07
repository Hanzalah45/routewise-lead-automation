{{-- A company's own Meta app, email account and AI key. Secrets are typed here once and never shown again. --}}
@php
    use App\Services\Integrations\{AiConnection, MetaApp, WorkspaceMail};
    $badge = fn (bool $on) => $on ? ['bg-ok-soft text-ok', __('Connected')] : ['bg-surface-3 text-ink-2', __('Optional, not connected')];
    $row = 'border-t border-line px-5 py-6 md:px-8';
    $metaOn = MetaApp::isConnected();
    $mailOn = WorkspaceMail::configured();
    $aiOn = AiConnection::ownProvider();
@endphp

<section id="own-mail" class="{{ $row }}">
    <div class="flex flex-wrap items-center gap-3"><h2 class="text-[18px] font-semibold">{{ __('Your own email account') }}</h2><span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ $badge($mailOn)[0] }}">{{ $badge($mailOn)[1] }}</span></div>
    <p class="mt-2 max-w-3xl text-[14px] text-ink-2">{{ __('Emails to your customers, booking emails and team alerts leave from your own address. Without it they use the HizFlow server\'s email service.') }}</p>
    <ol class="mt-2 grid max-w-3xl list-decimal gap-1.5 ps-5 text-[13.5px] text-ink-2">
        <li>{{ __('Open the SMTP settings of your email service (for example Google Workspace, Microsoft 365, Postmark, Brevo or Resend).') }}</li>
        <li>{{ __('Copy the server name, port, user name and password (often an "app password" or API key) into this form.') }}</li>
        <li>{{ __('Save, then press "Send me a test email" in the email card above.') }}</li>
    </ol>
    @if ($admin)
        <form method="post" action="{{ route('integrations.mail.save') }}" autocomplete="off" novalidate class="mt-4 grid max-w-2xl gap-4 sm:grid-cols-2">@csrf
            <x-ui.f-input name="host" id="om-host" label="{{ __('Server name (SMTP host)') }}" required maxlength="190" :value="old('host', $mail['host'])" placeholder="smtp.example.com"/>
            <x-ui.f-input name="port" id="om-port" label="{{ __('Port') }}" required inputmode="numeric" maxlength="4" :value="old('port', $mail['port'])" hint="{{ __('587, 465 or 2525. The connection is always encrypted.') }}"/>
            <x-ui.f-input name="username" id="om-user" label="{{ __('User name') }}" required maxlength="190" autocomplete="off" :value="old('username', $mail['username'])"/>
            <x-ui.f-input name="password" id="om-pass" label="{{ __('Password') }}" type="password" maxlength="500" autocomplete="new-password" hint="{{ $mailOn ? __('Leave empty to keep the saved password.') : __('Stored encrypted. It is never shown again.') }}"/>
            <x-ui.f-input name="from_address" id="om-from" label="{{ __('Send from this address') }}" type="email" required maxlength="190" :value="old('from_address', $mail['from_address'])"/>
            <x-ui.f-input name="from_name" id="om-name" label="{{ __('Name shown to the receiver') }}" maxlength="80" :value="old('from_name', $mail['from_name'])"/>
            <div class="sm:col-span-2"><button type="submit" class="{{ $main }}">{{ __('Save email account') }}</button></div>
        </form>
        @if ($mailOn)<div class="mt-3"><x-ui.confirm-delete :action="route('integrations.mail.remove')" message="{{ __('Emails use the HizFlow server\'s service again.') }}" label="{{ __('Remove') }}" confirm="{{ __('Yes, remove') }}"/></div>@endif
    @else
        <p class="mt-3 text-[13px] text-ink-3">{{ __('Only admins and owners connect integrations.') }}</p>
    @endif
</section>

<section id="own-meta" class="{{ $row }}">
    <div class="flex flex-wrap items-center gap-3"><h2 class="text-[18px] font-semibold">{{ __('Your own Meta app (WhatsApp and Facebook lead ads)') }}</h2><span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ $badge($metaOn)[0] }}">{{ $badge($metaOn)[1] }}</span></div>
    <p class="mt-2 max-w-3xl text-[14px] text-ink-2">{{ __('Needed to receive WhatsApp replies and Facebook or Instagram leads through your own Meta account. Skip it if whoever runs your HizFlow server already connected Meta for you.') }}</p>
    <ol class="mt-2 grid max-w-3xl list-decimal gap-1.5 ps-5 text-[13.5px] text-ink-2">
        <li>{{ __('At developers.facebook.com create an app of type Business, under your own business account.') }}</li>
        <li>{{ __('In the app\'s Basic settings, copy the App secret into the box below and save.') }}</li>
        <li>{{ __('Paste the addresses and the verify token that appear here into the app\'s Webhooks page. Subscribe to "messages" for WhatsApp and "leadgen" for lead ads.') }}</li>
        <li>{{ __('Then add your WhatsApp number in the WhatsApp card above, and your Facebook Page under Lead sources.') }}</li>
    </ol>
    @if ($admin)
        <form method="post" action="{{ route('integrations.metaapp.save') }}" autocomplete="off" novalidate class="mt-4 grid max-w-xl gap-4">@csrf
            <x-ui.f-input name="app_secret" id="ma-secret" label="{{ __('App secret') }}" type="password" required minlength="16" maxlength="128" autocomplete="new-password" hint="{{ __('Stored encrypted. It is never shown again.') }}"/>
            <div><button type="submit" class="{{ $main }}">{{ __('Save Meta app') }}</button></div>
        </form>
        @if ($metaOn)
            <dl class="mt-4 grid max-w-3xl gap-3">
                <div><dt class="text-[13px] text-ink-3">{{ __('WhatsApp webhook address') }}</dt><dd class="{{ $mono }} mt-1">{{ route('meta.own.whatsapp', MetaApp::key()) }}</dd></div>
                <div><dt class="text-[13px] text-ink-3">{{ __('Lead ads webhook address') }}</dt><dd class="{{ $mono }} mt-1">{{ route('meta.own.leads', MetaApp::key()) }}</dd></div>
                <div><dt class="text-[13px] text-ink-3">{{ __('Verify token') }}</dt><dd class="{{ $mono }} mt-1">{{ MetaApp::verifyToken() }}</dd></div>
            </dl>
            <div class="mt-3"><x-ui.confirm-delete :action="route('integrations.metaapp.remove')" message="{{ __('These addresses stop working.') }}" label="{{ __('Remove') }}" confirm="{{ __('Yes, remove') }}"/></div>
        @endif
    @else
        <p class="mt-3 text-[13px] text-ink-3">{{ __('Only admins and owners connect integrations.') }}</p>
    @endif
</section>

<section id="own-ai" class="{{ $row }}">
    <div class="flex flex-wrap items-center gap-3"><h2 class="text-[18px] font-semibold">{{ __('Your own AI key') }}</h2><span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ $badge((bool) $aiOn)[0] }}">{{ $badge((bool) $aiOn)[1] }}</span></div>
    <p class="mt-2 max-w-3xl text-[14px] text-ink-2">{{ __('Reads each enquiry, drafts replies for a person to check, and summarises calls. The AI company bills your own account. Without a key a simple rule-based reader is used, labelled "not AI".') }}</p>
    @if ($admin)
        <form method="post" action="{{ route('integrations.ai.save') }}" autocomplete="off" novalidate class="mt-4 grid max-w-xl gap-4">@csrf
            <x-ui.f-select name="provider" id="ai-provider" label="{{ __('AI service') }}" required>@foreach (AiConnection::PROVIDERS as $key => $name)<option value="{{ $key }}" @selected($aiOn === $key)>{{ $name }}</option>@endforeach</x-ui.f-select>
            <x-ui.f-input name="key" id="ai-key" label="{{ __('API key') }}" type="password" required minlength="20" maxlength="300" autocomplete="new-password" hint="{{ __('Stored encrypted. It is never shown again.') }}"/>
            <div>
                <label class="flex items-start gap-2.5 text-[13.5px]"><input type="checkbox" name="agree" value="1" class="mt-0.5 size-4 accent-[var(--accent)]">{{ __('I agree that the text of enquiries and calls is sent to this AI service, and that our privacy notice tells customers so.') }}</label>
                @error('agree')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror
            </div>
            <div><button type="submit" class="{{ $main }}">{{ __('Save AI key') }}</button></div>
        </form>
        @if ($aiOn)
            <div class="mt-3 flex flex-wrap items-start gap-2">
                <form method="post" action="{{ route('integrations.ai.check') }}">@csrf<button type="submit" class="{{ $btn }}">{{ __('Check the key') }}</button></form>
                <x-ui.confirm-delete :action="route('integrations.ai.remove')" message="{{ __('The rule-based reader is used again.') }}" label="{{ __('Remove') }}" confirm="{{ __('Yes, remove') }}"/>
            </div>
        @endif
    @else
        <p class="mt-3 text-[13px] text-ink-3">{{ __('Only admins and owners connect integrations.') }}</p>
    @endif
</section>
