@extends('layouts.shell')
@section('title', $contact->exists ? 'Edit contact' : 'Add contact')

@section('content')
<x-ui.form-page :title="$contact->exists ? 'Edit '.$contact->fullName() : 'Add contact'" sub="{{ __('Give at least a name, an email address or a phone number. Each email address can be used once in your workspace.') }}"
    :action="$contact->exists ? route('contacts.update', $contact) : route('contacts.store')" :method="$contact->exists ? 'put' : 'post'"
    :back="$contact->exists ? route('contacts.show', $contact) : route('contacts.index')" submit="{{ __('Save contact') }}">
    <x-ui.f-input name="first_name" autocomplete="off" label="{{ __('First name') }}" :value="$contact->first_name" maxlength="80"/>
    <x-ui.f-input name="last_name" autocomplete="off" label="{{ __('Last name') }}" :value="$contact->last_name" maxlength="80"/>
    <x-ui.f-input name="email" label="{{ __('Email') }}" type="email" autocomplete="off" :value="$contact->email" maxlength="190" hint="{{ __('Give a first name, a last name or an email address: at least one.') }}"/>
    @php $already = $errors->has('email') && filled(old('email')) ? \App\Models\Contact::where('email', old('email'))->when($contact->exists, fn ($q) => $q->whereKeyNot($contact->getKey()))->first() : null; @endphp
    @if ($already)<p class="col-span-full -mt-2 text-[13.5px]"><a href="{{ route('contacts.show', $already) }}" class="font-medium text-accent underline">Open {{ $already->fullName() }}</a> <span class="text-ink-3">{{ __('instead of adding them again.') }}</span></p>@endif
    <x-ui.f-input name="phone" label="{{ __('Phone') }}" type="tel" inputmode="tel" autocomplete="off" :value="$contact->phone" maxlength="40" hint="{{ __('With country code, for example +971 4 555 0188.') }}"/>
    <x-ui.f-input name="job_title" label="{{ __('Job title') }}" :value="$contact->job_title" maxlength="120"/>
    <div>
        <label for="company" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Company') }}</label>
        <input id="company" name="company" list="company-list" value="{{ old('company', $contact->company?->name) }}" maxlength="160" autocomplete="off" class="h-11 w-full rounded-xl border border-line bg-surface px-3.5 text-[14.5px] outline-none transition focus:border-accent">
        <datalist id="company-list">@foreach ($companies as $name)<option value="{{ $name }}">@endforeach</datalist>
        <p class="mt-1.5 text-[12.5px] text-ink-3">{{ __('Pick a company from the list, or type a new name to add it. At least 2 characters.') }}</p>
    </div>
    <x-ui.f-select name="country" label="{{ __('Country') }}"><option value="">{{ __('Not set') }}</option>@foreach ($countries as $code => $label)<option value="{{ $code }}" @selected(old('country', $contact->country) === $code)>{{ $label }}</option>@endforeach</x-ui.f-select>
    <x-ui.f-select name="owner_id" label="{{ __('Owner') }}"><option value="">{{ __('Unassigned') }}</option>@foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) old('owner_id', $contact->owner_id) === (string) $o->id)>{{ $o->name }}</option>@endforeach</x-ui.f-select>
</x-ui.form-page>
@endsection
