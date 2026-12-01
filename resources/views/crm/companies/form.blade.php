@extends('layouts.shell')
@section('title', $company->exists ? 'Edit company' : 'Add company')

@section('content')
<x-ui.form-page :title="$company->exists ? 'Edit '.$company->name : 'Add company'" sub="{{ __('A web domain is unique in your workspace.') }}"
    :action="$company->exists ? route('companies.update', $company) : route('companies.store')" :method="$company->exists ? 'put' : 'post'"
    :back="$company->exists ? route('companies.show', $company) : route('companies.index')" submit="{{ __('Save company') }}">
    <x-ui.f-input name="name" label="{{ __('Name') }}" :value="$company->name" required minlength="2" maxlength="160"/>
    <x-ui.f-input name="domain" label="{{ __('Web domain') }}" :value="$company->domain" placeholder="example.com" maxlength="190" inputmode="url" autocomplete="off" hint="{{ __('The website address, like example.com. Pasting a full link is fine; only the address is kept.') }}"/>
    <x-ui.f-input name="industry" label="{{ __('Industry') }}" :value="$company->industry" maxlength="80"/>
    <x-ui.f-select name="country" label="{{ __('Country') }}"><option value="">{{ __('Not set') }}</option>@foreach ($countries as $code => $label)<option value="{{ $code }}" @selected(old('country', $company->country) === $code)>{{ $label }}</option>@endforeach</x-ui.f-select>
    <x-ui.f-select name="owner_id" label="{{ __('Owner') }}"><option value="">{{ __('Unassigned') }}</option>@foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) old('owner_id', $company->owner_id) === (string) $o->id)>{{ $o->name }}</option>@endforeach</x-ui.f-select>
    <x-ui.f-area name="notes" label="{{ __('Notes') }}" :value="$company->notes" maxlength="2000"/>
</x-ui.form-page>
@endsection
