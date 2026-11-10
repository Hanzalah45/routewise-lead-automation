@extends('layouts.shell')
@section('title', 'New lead')

@section('content')
<x-ui.form-page title="New lead" sub="Add someone who called, walked in or was referred. Routewise scores the lead, picks an owner and starts the reply timer, just like a lead from your website."
    :action="route('leads.store')" :back="route('leads.list')" submit="Create lead">
    <x-ui.f-input name="name" label="Name" required minlength="2" maxlength="160"/>
    <x-ui.f-input name="company" label="Company" maxlength="190"/>
    <x-ui.f-input name="email" label="Email" type="email" maxlength="190" hint="Give an email or a phone number: at least one of the two."/>
    <x-ui.f-input name="phone" label="Phone (with country code)" type="tel" inputmode="tel" maxlength="40" placeholder="+971 4 555 0188"/>
    <x-ui.f-input name="job_title" label="Job title" maxlength="190"/>
    <x-ui.f-select name="country" label="Country"><option value="">Not set</option>@foreach ($countries as $code => $label)<option value="{{ $code }}" @selected(old('country') === $code)>{{ $label }}</option>@endforeach</x-ui.f-select>
    <x-ui.f-area name="message" label="Notes" rows="3" maxlength="4000" hint="What they asked for, up to 4,000 characters. Routewise reads it to judge how ready they are to buy."/>
    @if (app(\App\Support\RecordVisibility::class)->canReassign())<x-ui.f-select name="owner_id" label="Owner"><option value="">Choose by the routing rules</option>@foreach ($owners as $o)<option value="{{ $o->id }}" @selected((string) old('owner_id') === (string) $o->id)>{{ $o->name }}</option>@endforeach</x-ui.f-select>@endif
    <x-ui.f-select name="temperature" label="Temperature (your judgement)" hint="Kept apart from the score. A re-score never changes it."><option value="">Not set (use the score)</option>@foreach (['hot', 'warm', 'cold'] as $t)<option value="{{ $t }}" @selected(old('temperature') === $t)>{{ ucfirst($t) }}</option>@endforeach</x-ui.f-select>
    <x-ui.f-input name="temperature_reason" label="Why this temperature (optional)" wide maxlength="200"/>
    <div class="sm:col-span-2">
        <label class="flex items-start gap-3 text-[14px]"><input type="checkbox" id="consent" name="consent" value="1" @checked(old('consent')) class="mt-1 size-4 accent-[var(--color-accent)]"><span>This person has agreed to be contacted<span class="mt-0.5 block text-[12.5px] text-ink-3">Ticking this records consent. Leaving it empty records nothing; it is not a refusal.</span></span></label>
    </div>
</x-ui.form-page>
@endsection
