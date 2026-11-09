@extends('layouts.shell')
@section('title', $deal->exists ? 'Edit deal' : 'New deal')

@php $amount = $deal->amount_cents !== null ? number_format($deal->amount_cents / 100, $deal->amount_cents % 100 === 0 ? 0 : 2, '.', '') : ''; @endphp

@section('content')
<x-ui.form-page :title="$deal->exists ? 'Edit '.$deal->name : 'New deal'" sub="Amounts are stored per currency and never converted."
    :action="$deal->exists ? route('deals.update', $deal) : route('deals.store')" :method="$deal->exists ? 'put' : 'post'"
    :back="$deal->exists ? route('deals.show', $deal) : route('deals.focus')" submit="Save deal">
    <x-ui.f-input name="name" label="Deal name" :value="$deal->name" wide required minlength="2" maxlength="160"/>
    <x-ui.f-input name="amount" label="Amount" :value="$amount" inputmode="decimal" placeholder="12500" maxlength="15" hint="Numbers only, like 12500 or 12,500.50."/>
    <x-ui.f-select name="currency" label="Currency" required>@foreach (\App\Models\Deal::CURRENCIES as $cur)<option value="{{ $cur }}" @selected(old('currency', $deal->currency ?: 'USD') === $cur)>{{ $cur }}</option>@endforeach</x-ui.f-select>
    <x-ui.f-select name="amount_status" label="This amount is" hint="Leave the amount empty to keep it Not set. Choose Confirmed only for a figure that is agreed.">
        <option value="estimated" @selected(old('amount_status', $deal->amount_status ?? 'estimated') === 'estimated')>Estimated</option>
        <option value="confirmed" @selected(old('amount_status', $deal->amount_status) === 'confirmed')>Confirmed</option>
    </x-ui.f-select>
    <x-ui.f-input name="expected_close_on" label="Expected close" type="date" :value="$deal->expected_close_on?->format('Y-m-d')"/>
    <x-ui.f-select name="stage_id" label="Stage">@foreach ($pipeline->stages as $s)<option value="{{ $s->id }}" @selected((string) old('stage_id', $deal->stage_id ?? $pipeline->stages->firstWhere('kind', 'open')?->id) === (string) $s->id)>{{ $s->name }}</option>@endforeach</x-ui.f-select>
    <x-ui.f-select name="owner_id" label="Owner"><option value="">Unassigned</option>@foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) old('owner_id', $deal->owner_id) === (string) $o->id)>{{ $o->name }}</option>@endforeach</x-ui.f-select>
    <x-ui.f-select name="contact_id" label="Contact"><option value="">None</option>@foreach ($contacts as $c)<option value="{{ $c->id }}" @selected((string) old('contact_id', $deal->contact_id) === (string) $c->id)>{{ $c->fullName() }}{{ $c->email ? ' · '.$c->email : '' }}</option>@endforeach</x-ui.f-select>
    <x-ui.f-select name="company_id" label="Company"><option value="">None</option>@foreach ($companies as $c)<option value="{{ $c->id }}" @selected((string) old('company_id', $deal->company_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach</x-ui.f-select>
    <x-ui.f-input name="lost_reason" label="Reason, if lost (optional)" :value="$deal->lost_reason" wide maxlength="190"/>
</x-ui.form-page>
@endsection
