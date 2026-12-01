@extends('layouts.shell')
@section('title', $owner->exists ? 'Edit '.$owner->name : 'Add lead owner')

@section('content')
<x-ui.form-page :title="$owner->exists ? 'Edit '.$owner->name : 'Add lead owner'" sub="{{ __('A lead owner is a person new leads are given to. HizFlow checks the country, then the customer type, then who has the fewest leads today.') }}"
    :action="$owner->exists ? route('owners.update', $owner) : route('owners.store')" :method="$owner->exists ? 'put' : 'post'" :back="route('owners.index')" submit="{{ __('Save owner') }}">
    <x-ui.f-input name="name" label="{{ __('Name') }}" :value="$owner->name" required minlength="2" maxlength="120" autocomplete="off"/>
    <x-ui.f-input name="email" label="{{ __('Email') }}" type="email" :value="$owner->email" required maxlength="190" autocomplete="off"/>
    <x-ui.f-input name="regions" label="{{ __('Countries') }}" :value="$owner->regions" placeholder="US, CA" maxlength="120" hint="{{ __('Two-letter country codes separated by commas, for example US, GB (United Kingdom) or CH (Switzerland). Leave empty to cover any country.') }}"/>
    <fieldset class="min-w-0 border-0 p-0">
        <legend class="mb-1.5 text-[13px] font-medium text-ink-2">{{ __('Customer type') }}</legend>
        <input type="hidden" name="segments_form" value="1">
        @php($mine = array_filter(array_map('trim', explode(',', (string) old('segments', $owner->segments)))))
        <div class="flex flex-wrap gap-x-5 gap-y-2 pt-1 text-[14px]">
            <label class="flex min-h-11 items-center gap-2 md:min-h-0"><input type="checkbox" name="segments_list[]" value="enterprise" class="size-4 accent-[var(--accent)]" @checked(in_array('enterprise', $mine, true) || in_array('enterprise', (array) old('segments_list', []), true))>{{ __('Large accounts (hot leads, senior titles)') }}</label>
            <label class="flex min-h-11 items-center gap-2 md:min-h-0"><input type="checkbox" name="segments_list[]" value="smb" class="size-4 accent-[var(--accent)]" @checked(in_array('smb', $mine, true) || in_array('smb', (array) old('segments_list', []), true))>{{ __('Small businesses') }}</label>
        </div>
        <p class="mt-1.5 text-[12.5px] text-ink-3">{{ __('Tick none to take any kind of lead.') }}</p>
        @error('segments')<p class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
    </fieldset>
    <x-ui.f-input name="capacity_per_day" label="{{ __('Leads per day') }}" type="number" :value="$owner->capacity_per_day" required min="1" max="500" hint="{{ __('How many new leads this person can take in a day (1 to 500).') }}"/>
    <x-ui.f-input name="away_until" label="{{ __('Away until') }}" type="datetime-local" :value="$owner->away_until ? app(\App\Support\WorkspaceTime::class)->input($owner->away_until) : ''" hint="Leave empty if this person is working. While they are away they get no new leads, and leads they already hold stay with them. Times are in {{ app(\App\Support\WorkspaceTime::class)->zone() }}."/>
    @if (config('routewise.crm.driver') !== 'native')<x-ui.f-input name="crm_owner_id" label="{{ __('CRM owner id') }}" :value="$owner->crm_owner_id" placeholder="own_101" maxlength="60" hint="{{ __('Only if you use an outside CRM that needs it. Leave empty with the built-in CRM.') }}"/>@endif
    <x-ui.f-select name="user_id" label="{{ __('Linked login') }}" wide hint="{{ __('The sign-in this person uses, so they see their own leads.') }}"><option value="">{{ __('Not linked') }}</option>@foreach ($members as $m)<option value="{{ $m->id }}" @selected((string) old('user_id', $owner->user_id) === (string) $m->id) @disabled(($linked[$m->id] ?? null) !== null && (int) $owner->user_id !== $m->id)>{{ $m->name }} ({{ $m->email }})@if (($linked[$m->id] ?? null) !== null && (int) $owner->user_id !== $m->id) is linked to {{ $linked[$m->id] }}@endif</option>@endforeach</x-ui.f-select>
    <div class="sm:col-span-2 border-t border-line pt-5" id="whatsapp-alerts">
        <h2 class="text-[13.5px] font-semibold">{{ __('WhatsApp alerts (optional)') }}</h2>
        <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Besides email, this person can get an alert on their own WhatsApp when a lead is assigned or goes unanswered. You switch it on per step on the') }} <a href="{{ route('alerts.edit') }}" class="underline">{{ __('Alerts') }}</a> {{ __('page. Meta charges your WhatsApp Business account for each one.') }}</p>
    </div>
    <x-ui.f-input name="whatsapp_number" label="{{ __('WhatsApp number') }}" type="tel" inputmode="tel" autocomplete="off" :value="$owner->whatsapp_e164" placeholder="+971 4 555 0188" maxlength="30" hint="{{ __('Their own number, with the country code. Leave empty for email only.') }}"/>
    <div class="sm:col-span-2">
        <label class="flex min-h-11 items-start gap-3 text-[14px] md:min-h-0"><input type="checkbox" name="whatsapp_allowed" value="1" @checked(old('whatsapp_allowed', $owner->canGetWhatsAppAlerts() ? 1 : 0)) class="mt-1 size-4 accent-[var(--color-accent)]"><span>{{ __('This person has agreed to get alerts on WhatsApp') }}<span class="mt-0.5 block text-[12.5px] text-ink-3">{{ __('Tick only if they said yes. Alerts are never sent without this. They can write STOP in WhatsApp at any time to stop them.') }}</span></span></label>
        @if ($owner->exists && $owner->whatsapp_opted_out_at)
            <p class="mt-2 rounded-lg bg-warn-soft px-3 py-2 text-[12.5px] font-medium text-warn" role="status">{{ $owner->name }} wrote STOP on {{ app(\App\Support\WorkspaceTime::class)->show($owner->whatsapp_opted_out_at, 'j M Y, H:i') }}. No WhatsApp alerts are sent. Tick the box again, once they agree, to switch them back on.</p>
        @elseif ($owner->exists && $owner->whatsapp_consent_at)
            <p class="mt-2 text-[12.5px] text-ink-3">Allowed on {{ app(\App\Support\WorkspaceTime::class)->show($owner->whatsapp_consent_at, 'j M Y') }}@if ($owner->whatsapp_consent_by) by {{ \App\Models\User::find($owner->whatsapp_consent_by)?->name ?? 'a former admin' }}@endif.</p>
        @endif
        @unless (\App\Services\Messaging\WhatsAppConnection::alertsReady())
            <p class="mt-2 text-[12.5px] text-ink-3">@if (\App\Services\Messaging\WhatsAppConnection::planAllows())WhatsApp is not connected with an alert template yet, so for now this person gets email only. Set it up under <a href="{{ route('integrations.index') }}" class="underline">{{ __('Integrations') }}</a>.@else WhatsApp alerts are not part of your plan, so this person gets email only. They are included in Growth: see <a href="{{ route('billing.show') }}" class="underline">{{ __('Plan and usage') }}</a>.@endif</p>
        @endunless
        @if ($owner->exists && $owner->canGetWhatsAppAlerts() && \App\Services\Messaging\WhatsAppConnection::alertsReady())
            <p class="mt-3"><button type="submit" formaction="{{ route('owners.whatsapp.test', $owner) }}" class="inline-flex h-10 items-center rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Send a test alert') }}</button> <span class="ms-2 text-[12.5px] text-ink-3">{{ __('Sends one message to the saved number.') }}</span></p>
        @endif
    </div>
    @if ($owner->exists)
    <div class="sm:col-span-2">
        <label class="flex items-start gap-3 text-[14px]"><input type="hidden" name="active" value="0"><input type="checkbox" name="active" value="1" @checked(old('active', $owner->active)) class="mt-1 size-4 accent-[var(--color-accent)]"><span>{{ __('Receives new leads') }}<span class="mt-0.5 block text-[12.5px] text-ink-3">{{ __('Turn this off to pause the person. Leads they already hold stay with them until you hand them over.') }}</span></span></label>
    </div>
    @endif
</x-ui.form-page>
@endsection
