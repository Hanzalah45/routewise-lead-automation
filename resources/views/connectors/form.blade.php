@extends('layouts.shell')
@section('title', $connector ? $connector->name : 'Connect '.$kinds[$kind])

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ $connector ? $connector->name : 'Connect '.$kinds[$kind] }}</h1>
        <p class="mt-1 text-[14px] text-ink-2"><a href="{{ route('connectors.index') }}" class="underline">{{ __('Your other tools') }}</a> · {{ $kinds[$kind] }}</p>
    </header>

    <div class="w-full min-w-0 max-w-xl border-t border-line px-5 py-6 md:px-8">
        @if (session('signing_secret'))
            <div class="mb-5 rounded-xl border border-line-strong bg-surface-2 px-4 py-4" role="status">
                <p class="text-[14px] font-medium">{{ __('Signing key') }}</p>
                <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Your receiver can use it to check a message really came from HizFlow. It is shown only now.') }}</p>
                <input type="text" readonly value="{{ session('signing_secret') }}" aria-label="{{ __('Signing key') }}" class="mt-3 h-11 w-full select-all rounded-lg border border-line bg-surface px-3 font-mono text-[13px]">
            </div>
        @endif
        @if ($connector?->last_error)<p class="mb-4 rounded-xl bg-late-soft px-4 py-3 text-[13.5px] text-late" role="alert">Last problem: {{ $connector->last_error }}</p>@endif

        <form method="post" action="{{ $connector ? route('connectors.update', $connector->uuid) : route('connectors.store') }}" novalidate>@csrf @if ($connector) @method('PUT') @else <input type="hidden" name="kind" value="{{ $kind }}"> @endif
            <div class="flex flex-col gap-5">
                <x-ui.f-input name="name" label="{{ __('Name (only for you)') }}" :value="$connector?->name ?? ($kind === 'webhook' ? 'Web address' : $kinds[$kind])" maxlength="80" required/>
                @if ($kind === 'webhook')
                    <x-ui.f-input name="url" label="{{ __('Web address that receives each lead') }}" type="url" maxlength="500" :required="! $connector" placeholder="https://hooks.zapier.com/hooks/catch/..." :hint="$connector ? 'Now sending to '.$host.'. Leave empty to keep the saved address.' : 'Paste the address from Zapier, Make, n8n or your Google Apps Script. It must start with https://'"/>
                @else
                    <x-ui.f-input name="token" label="{{ $kind === 'hubspot' ? 'HubSpot private app token' : 'Pipedrive API token' }}" type="password" maxlength="300" :required="! $connector" autocomplete="off"
                        :hint="$connector ? 'Saved and hidden. Leave empty to keep it.' : ($kind === 'hubspot' ? 'In HubSpot: Settings, Integrations, Private apps. Give it the scopes crm.objects.contacts read and write.' : 'In Pipedrive: your name, Personal preferences, API. Copy the personal API token.')"/>
                @endif
                @if ($connector)
                    <label class="flex items-start gap-3 text-[14px]"><input type="checkbox" name="active" value="1" class="mt-1 h-5 w-5" @checked(old('active', $connector->active ? 1 : 0))><span><b>{{ __('Send new leads here') }}</b><span class="block text-[12.5px] text-ink-3">{{ __('Untick to pause. Leads saved while paused are not queued; use "Copy earlier leads" below to catch up.') }}</span></span></label>
                @endif
            </div>
            <div class="mt-6 flex items-center gap-3">
                <button type="submit" class="h-11 rounded-xl bg-accent px-5 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Save') }}</button>
                <a href="{{ route('connectors.index') }}" class="text-[13.5px] text-ink-3 hover:text-ink">{{ __('Back') }}</a>
            </div>
        </form>

        @if ($connector)
            <div class="mt-8 flex flex-wrap gap-2 border-t border-line pt-6">
                <form method="post" action="{{ route('connectors.test', $connector->uuid) }}">@csrf<button type="submit" class="h-10 rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 hover:bg-surface-3">{{ __('Test the connection') }}</button></form>
                <a href="{{ route('connectors.deliveries', $connector->uuid) }}" class="inline-flex h-10 items-center rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 hover:bg-surface-3">What was sent</a>
                @if ($kind === 'webhook')<form method="post" action="{{ route('connectors.rotate', $connector->uuid) }}">@csrf<button type="submit" class="h-10 rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 hover:bg-surface-3">{{ __('Make a new signing key') }}</button></form>@endif
            </div>
            <p class="mt-2 text-[12.5px] text-ink-3">{{ $kind === 'webhook' ? 'The test sends one small message that holds no lead.' : 'The test only reads from the tool. It sends no lead.' }}</p>

            <h2 class="mt-8 text-[15px] font-semibold">{{ __('Copy earlier leads') }}</h2>
            @if ($backfillCount > 0)
                <p class="mt-1 text-[13.5px] text-ink-2">{{ number_format($backfillCount) }} saved lead{{ $backfillCount === 1 ? '' : 's' }} {{ $backfillCount === 1 ? 'has' : 'have' }} not been sent here @if ($backfillCount >= 500) (up to 500 at a time)@endif. This puts real contacts into your {{ $kinds[$kind] }} account.</p>
                <form method="post" action="{{ route('connectors.backfill', $connector->uuid) }}" class="mt-3">@csrf
                    <label class="flex items-start gap-3 text-[14px]"><input type="checkbox" name="confirm" value="1" class="mt-1 h-5 w-5"><span>Yes, copy these leads to {{ $kinds[$kind] }}.</span></label>
                    @error('confirm')<p class="mt-1 text-[12.5px] text-late">{{ $message }}</p>@enderror
                    <button type="submit" class="mt-3 h-10 rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 hover:bg-surface-3">{{ __('Copy earlier leads') }}</button>
                </form>
            @else
                <p class="mt-1 text-[13.5px] text-ink-3">{{ __('Every saved lead has already been sent or queued here.') }}</p>
            @endif

            <h2 class="mt-8 text-[15px] font-semibold">{{ __('Remove this tool') }}</h2>
            <div class="mt-2"><x-ui.confirm-delete :action="route('connectors.destroy', $connector->uuid)" message="{{ __('HizFlow stops sending leads to this tool. Leads already copied stay in that tool.') }}" label="{{ __('Remove') }}" confirm="{{ __('Yes, remove it') }}"/></div>
        @endif

        @if ($kind === 'webhook')
            <h2 class="mt-8 text-[15px] font-semibold">{{ __('Google Sheet in five minutes') }}</h2>
            <ol class="mt-2 list-decimal space-y-1.5 ps-5 text-[13.5px] text-ink-2">
                <li>{{ __('Save this page first. Copy the signing key it shows you.') }}</li>
                <li>{{ __('In your Sheet choose Extensions, Apps Script, and paste the script below. Put your signing key where it says so. (Google Apps Script cannot read request headers, so for a Sheet the key travels inside the message itself, over https. Use this key for this Sheet only and replace it from this page if the script is ever shared.)') }}</li>
                <li>{{ __('Deploy, New deployment, Web app. Who has access: Anyone. Copy its address into the box above and save.') }}</li>
                <li>{{ __('Press "Test the connection". Each new lead then adds a row.') }}</li>
            </ol>
            <pre class="mt-3 overflow-x-auto rounded-xl border border-line bg-surface-2 p-3 text-[12px] leading-5" tabindex="0" aria-label="{{ __('Google Apps Script') }}">@verbatim
function doPost(e) {
  var d = JSON.parse(e.postData.contents);
  if (d.key !== 'PASTE_YOUR_SIGNING_KEY_HERE') return ContentService.createTextOutput('refused');
  if (d.event !== 'lead.created') return ContentService.createTextOutput('ok');
  var l = d.lead;
  SpreadsheetApp.getActiveSheet().appendRow([l.received_at, l.name, l.email, l.phone, l.company, l.message, l.source, l.tier, l.score, l.routewise_url]);
  return ContentService.createTextOutput('ok');
}
@endverbatim</pre>
        @endif
    </div>
</div>
@endsection
