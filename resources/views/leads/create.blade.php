@extends('layouts.app')
@section('title', 'New lead')

@section('content')
<x-page-head title="New lead" sub="For a lead that did not come through a webhook, such as a phone call or a referral. It is scored, routed and saved to the CRM like any other lead."/>

<form method="post" action="{{ route('leads.store') }}" class="panel" novalidate>
    @csrf
    <div class="panel-body">
        <div class="row g-3" style="max-width:56rem">
            <div class="col-md-6"><label class="form-label" for="name">Name</label><input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name') }}" maxlength="160" required>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="company">Company</label><input class="form-control @error('company') is-invalid @enderror" id="company" name="company" value="{{ old('company') }}" maxlength="190">@error('company')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="email">Email</label><input class="form-control @error('email') is-invalid @enderror" id="email" type="email" name="email" value="{{ old('email') }}" maxlength="190">@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="phone">Phone, with country code</label><input class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" value="{{ old('phone') }}" maxlength="40" placeholder="+971 4 555 0188">@error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">An email address or a phone number is required.</div></div>
            <div class="col-md-6"><label class="form-label" for="job_title">Job title</label><input class="form-control" id="job_title" name="job_title" value="{{ old('job_title') }}" maxlength="190"></div>
            <div class="col-md-6"><label class="form-label" for="country">Country</label><select class="form-select @error('country') is-invalid @enderror" id="country" name="country"><option value="">Not set</option>@foreach($countries as $code => $label)<option value="{{ $code }}" @selected(old('country') === $code)>{{ $label }}</option>@endforeach</select>@error('country')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><label class="form-label" for="message">Notes</label><textarea class="form-control @error('message') is-invalid @enderror" id="message" name="message" rows="3" maxlength="4000">{{ old('message') }}</textarea>@error('message')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">What they asked for. Scoring and the message reader use this text.</div></div>

            <div class="col-md-6"><label class="form-label" for="owner_id">Owner</label><select class="form-select @error('owner_id') is-invalid @enderror" id="owner_id" name="owner_id"><option value="">Choose by the routing rules</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected((string) old('owner_id') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>@error('owner_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="temperature">Temperature (your judgement)</label><select class="form-select @error('temperature') is-invalid @enderror" id="temperature" name="temperature"><option value="">Not set: show the calculated tier</option>@foreach(['hot', 'warm', 'cold'] as $t)<option value="{{ $t }}" @selected(old('temperature') === $t)>{{ ucfirst($t) }}</option>@endforeach</select>@error('temperature')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">Kept apart from the score. A re-score never changes it.</div></div>
            <div class="col-12"><label class="form-label" for="temperature_reason">Why this temperature (optional)</label><input class="form-control @error('temperature_reason') is-invalid @enderror" id="temperature_reason" name="temperature_reason" value="{{ old('temperature_reason') }}" maxlength="200">@error('temperature_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>

            <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="consent" name="consent" value="1" @checked(old('consent'))><label class="form-check-label" for="consent">This person has agreed to be contacted</label></div><div class="form-text">Ticking this records consent. Leaving it empty records nothing; it is not a refusal.</div></div>
        </div>
    </div>
    <div class="panel-body border-top d-flex gap-2">
        <button class="btn btn-primary btn-sm" type="submit">Create lead</button>
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('leads.index') }}">Cancel</a>
    </div>
</form>
@endsection
