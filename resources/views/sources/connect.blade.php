@extends('layouts.shell')
@section('title', 'Connect '.$source->name)

@php
    $admin = auth()->user()->isAdmin();
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $field = 'w-full rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition focus:border-accent disabled:opacity-60';
    $label = 'mb-1 block text-[12.5px] font-medium text-ink-2';
    $main = 'h-10 rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]';
    $btn = 'inline-flex h-10 items-center rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3';
    $copy = 'inline-flex h-9 shrink-0 items-center rounded-lg border border-line-strong px-2.5 text-[12.5px] font-medium text-ink-2 transition hover:bg-surface-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <a href="{{ route('sources.index') }}" class="-my-3 inline-block py-3 text-[13px] text-ink-3 transition hover:text-ink"><span class="inline-block rtl:rotate-180" aria-hidden="true">&larr;</span> {{ __('Lead sources') }}</a>
        <h1 class="mt-3 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Connect {{ $source->name }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Every enquiry from this source lands in HizFlow the moment it is sent, with the person owning it and the reply timer running.') }}</p>
    </header>

    @unless ($admin)<p class="mx-5 mb-3 rounded-xl bg-surface-3 px-4 py-2.5 text-[13px] text-ink-2 md:mx-8" role="note">{{ __('Read-only. Only admins can change how a source is connected.') }}</p>@endunless

    <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Website form') }}">
        <h2 class="{{ $h }}">{{ __('Website form') }}</h2>
        <p class="mt-2 max-w-2xl text-[14px] text-ink-2">{{ __('Put an enquiry form on your website. Visitors fill it in, and each message becomes a lead here. Nothing to install: you paste a short piece of code, or send it to whoever looks after your website.') }}</p>

        <form method="post" action="{{ route('sources.form.save', $source) }}" class="mt-5 grid max-w-2xl gap-4" novalidate>
            @csrf @method('PUT')
            <label class="flex cursor-pointer items-start gap-2.5 text-[14px]">
                <input type="hidden" name="form_enabled" value="0">
                <input type="checkbox" name="form_enabled" value="1" class="mt-1 size-4 accent-[var(--accent)]" @checked(old('form_enabled', $source->form_enabled)) @disabled(! $admin)>
                <span><b class="font-medium">{{ __('Accept messages from the website form') }}</b><span class="block text-[12.5px] text-ink-3">{{ __('Switch it off any time. Visitors then see a polite message that it is not available.') }}</span></span>
            </label>

            <div>
                <label class="{{ $label }}" for="allowed_origins">{{ __('Websites allowed to use the form') }}</label>
                <textarea id="allowed_origins" name="allowed_origins" rows="3" maxlength="1500" placeholder="{{ __('www.your-website.com') }}" @disabled(! $admin) @error('allowed_origins') aria-invalid="true" @enderror class="{{ $field }} py-2 @error('allowed_origins') border-late @enderror">{{ old('allowed_origins', $source->allowed_origins) }}</textarea>
                @error('allowed_origins')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror
                <p class="mt-1 text-[12.5px] text-ink-3">One website per line. Browsers only let these sites send messages from a visitor's page. This is a tidiness setting, not protection: someone who wants to can still post to the form from a script, so spam is stopped by the hidden spam-trap field, the rate limit and the duplicate checks, not by this list. @if ($source->form_enabled && $source->allowedHosts() === [])<b class="font-medium text-warn">{{ __('Right now the list is empty, so any website can use the form. Add yours to stop others.') }}</b>@else Leave it empty to allow any website.@endif</p>
            </div>

            <div>
                <label class="{{ $label }}" for="thanks_message">{{ __('Message the visitor sees after sending') }}</label>
                <input id="thanks_message" name="thanks_message" maxlength="200" value="{{ old('thanks_message', $source->thanks_message) }}" placeholder="Thank you. We have your message and will reply soon." @disabled(! $admin) @error('thanks_message') aria-invalid="true" @enderror class="{{ $field }} h-10 @error('thanks_message') border-late @enderror">
                @error('thanks_message')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror
                <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Shown on a plain page, unless your website sends the visitor to its own thank-you page (see the code below).') }}</p>
            </div>

            @if ($admin)
                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" class="{{ $main }}">{{ __('Save') }}</button>
                </div>
            @endif
        </form>

        @if ($source->form_enabled)
            <div class="mt-6 max-w-3xl">
                <p class="{{ $h }}">{{ __('The code for your website') }}</p>
                <p class="mt-1 text-[13px] text-ink-3">{{ __('Paste this where the form should appear. A web developer can restyle it freely; keep the field names and the hidden "_gotcha" field.') }}</p>
                <div class="mt-2" x-data="copyBtn" data-target="form-code">
                    <pre id="form-code" class="max-h-96 overflow-auto whitespace-pre rounded-xl bg-surface-2 p-4 text-[12.5px] leading-5 text-ink-2">{{ $snippet }}</pre>
                    <button type="button" class="{{ $copy }} mt-2" x-on:click="copy" aria-label="{{ __('Copy the form code') }}"><span x-text="label">{{ __('Copy the code') }}</span></button>
                </div>

                <div class="mt-4 rounded-xl bg-surface-2 px-4 py-3 text-[13px] text-ink-2" role="note">
                    <b class="font-medium text-ink">{{ __('Note for your web developer.') }}</b> {{ __('The form posts to') }} <code class="break-all">{{ $source->formUrl() }}</code>. Fields: name, email or phone (one is required), message, consent, plus optional utm_source, utm_medium, utm_campaign, gclid, fbclid, page_url and referrer. A script can send the same as JSON and gets <code>{"ok": true}</code> back.
                </div>

                @if ($admin)
                    <form method="post" action="{{ route('sources.form.test', $source) }}" class="mt-4" x-data="busyForm" @submit="start" data-busy="Sending…">@csrf<button type="submit" class="{{ $btn }}">{{ __('Send a test message through the form') }}</button></form>
                    <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Adds a real test lead that you can open, so you know the whole path works.') }}</p>
                @endif
            </div>
        @endif
    </section>

    <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Google Ads') }}">
        <h2 class="{{ $h }}">{{ __('Google Ads lead forms') }}</h2>
        <p class="mt-2 max-w-2xl text-[14px] text-ink-2">{{ __('If you run Google Ads with a lead form, each person who fills it in arrives here within seconds, with the campaign they came from.') }}</p>
        <ol class="mt-3 max-w-2xl list-decimal space-y-1 ps-5 text-[13.5px] text-ink-2">
            <li>{{ __('In Google Ads, open your lead form and find') }} <b class="font-medium">{{ __('Lead delivery') }}</b>{{ __(', then') }} <b class="font-medium">{{ __('Webhook integration') }}</b>.</li>
            <li>{{ __('Paste the address and the key below.') }}</li>
            <li>{{ __('Press') }} <b class="font-medium">{{ __('Send test data') }}</b> {{ __('in Google Ads. A test lead appears in your Leads list.') }}</li>
        </ol>
        <dl class="mt-4 grid max-w-3xl gap-3">
            <div x-data="copyBtn" data-target="g-url">
                <dt class="text-[12px] text-ink-3">{{ __('Webhook URL') }}</dt>
                <dd class="mt-1 flex items-center gap-2"><code id="g-url" class="min-w-0 flex-1 break-all rounded-lg bg-surface-2 px-3 py-2 text-[12.5px] text-ink">{{ $source->googleUrl() }}</code><button type="button" class="{{ $copy }}" x-on:click="copy" aria-label="{{ __('Copy the Google Ads address') }}"><span x-text="label">{{ __('Copy') }}</span></button></dd>
            </div>
            <div x-data="copyBtn" data-target="g-key">
                <dt class="text-[12px] text-ink-3">{{ __('Key') }}</dt>
                <dd class="mt-1 flex items-center gap-2"><code id="g-key" class="min-w-0 flex-1 break-all rounded-lg bg-surface-2 px-3 py-2 text-[12.5px] text-ink">{{ $admin ? $source->googleKey() : '••••••••••••' }}</code>@if ($admin)<button type="button" class="{{ $copy }}" x-on:click="copy" aria-label="{{ __('Copy the Google Ads key') }}"><span x-text="label">{{ __('Copy') }}</span></button>@endif</dd>
            </div>
        </dl>
        <p class="mt-2 max-w-2xl text-[12.5px] text-ink-3">{{ __('Only Google knows this key. If you rotate this source\'s secret on the Lead sources page, the key changes and you paste the new one into Google Ads.') }}</p>
    </section>

    <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Facebook and Instagram') }}">
        <h2 class="{{ $h }}">{{ __('Facebook and Instagram lead ads') }}</h2>
        @if (blank(config('routewise.meta.app_secret')) || blank(config('routewise.meta.verify_token')))
            <p class="mt-2 max-w-2xl text-[14px] text-ink-2">{{ __('Not available on this server yet. The person who runs HizFlow has to connect it to a Meta app first.') }}</p>
        @else
            <p class="mt-2 max-w-2xl text-[14px] text-ink-2">{{ __('When someone fills in a lead form on your Facebook or Instagram ad, they arrive here within seconds, with the ad and campaign they came from.') }}</p>
            @if ($source->meta_page_id)
                <p class="mt-3 text-[14px]"><span class="rounded-full bg-ok-soft px-2.5 py-1 text-[12.5px] font-medium text-ok">{{ __('Connected') }}</span> <span class="ms-1 text-ink-2">Page {{ $source->meta_page_id }}</span></p>
                @if ($source->last_failed_at && (! $source->last_used_at || $source->last_failed_at->gt($source->last_used_at)))<p class="mt-2 max-w-2xl rounded-xl bg-late-soft px-4 py-2.5 text-[13px] text-late" role="alert">The last lead from Facebook could not be read ({{ $source->last_failed_at->diffForHumans() }}). Paste a new access token below.</p>@endif
                @if ($admin)<div class="mt-3"><x-ui.confirm-delete :action="route('sources.meta.disconnect', $source)" :message="'Disconnect the Facebook Page? New leads from its forms stop arriving here.'" label="{{ __('Disconnect Facebook') }}" confirm="{{ __('Yes, disconnect') }}"/></div>@endif
            @endif
            @if ($admin)
                <form method="post" action="{{ route('sources.meta.save', $source) }}" class="mt-4 grid max-w-2xl gap-3" novalidate>
                    @csrf @method('PUT')
                    <div>
                        <label class="{{ $label }}" for="meta_page_id">{{ __('Facebook Page number') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                        <input id="meta_page_id" name="meta_page_id" inputmode="numeric" maxlength="30" value="{{ old('meta_page_id', $source->meta_page_id) }}" @error('meta_page_id') aria-invalid="true" @enderror class="{{ $field }} h-10 @error('meta_page_id') border-late @enderror">
                        @error('meta_page_id')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="{{ $label }}" for="meta_token">{{ __('Page access token') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                        <input id="meta_token" name="meta_token" type="password" autocomplete="off" maxlength="1000" @error('meta_token') aria-invalid="true" @enderror class="{{ $field }} h-10 @error('meta_token') border-late @enderror">
                        @error('meta_token')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror
                        <p class="mt-1 text-[12.5px] text-ink-3">{{ __('A token that is allowed to read leads for this Page. It is stored encrypted and never shown again.') }}</p>
                    </div>
                    <div><button type="submit" class="h-10 rounded-xl border border-line-strong px-5 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ $source->meta_page_id ? 'Replace the token' : 'Connect the Page' }}</button></div>
                </form>
                <p class="mt-3 max-w-2xl text-[12.5px] text-ink-3">{{ __('One-time setup for whoever runs HizFlow: in the Meta app\'s Webhooks settings, subscribe to') }} <b class="font-medium">{{ __('leadgen') }}</b> {{ __('for Pages with the address') }} <code class="break-all">{{ url('/api/v1/meta/leads') }}</code> and the verify token set on the server.</p>
            @endif
        @endif
    </section>
</div>
@endsection
