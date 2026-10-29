@extends('layouts.app')
@section('title', $contact->exists ? 'Edit contact' : 'Add contact')

@section('content')
<x-page-head :title="$contact->exists ? 'Edit '.$contact->fullName() : 'Add contact'" sub="Email addresses are unique in your workspace."/>

<form method="post" action="{{ $contact->exists ? route('contacts.update', $contact) : route('contacts.store') }}" class="panel" novalidate>
    @csrf @if($contact->exists) @method('PUT') @endif
    <div class="panel-body">
        <div class="row g-3" style="max-width:56rem">
            <div class="col-md-6"><label class="form-label" for="first_name">First name</label><input class="form-control @error('first_name') is-invalid @enderror" id="first_name" name="first_name" value="{{ old('first_name', $contact->first_name) }}" maxlength="80">@error('first_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="last_name">Last name</label><input class="form-control @error('last_name') is-invalid @enderror" id="last_name" name="last_name" value="{{ old('last_name', $contact->last_name) }}" maxlength="80">@error('last_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="email">Email</label><input class="form-control @error('email') is-invalid @enderror" id="email" type="email" name="email" value="{{ old('email', $contact->email) }}" maxlength="190">@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="phone">Phone</label><input class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" value="{{ old('phone', $contact->phone) }}" maxlength="40">@error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="job_title">Job title</label><input class="form-control" id="job_title" name="job_title" value="{{ old('job_title', $contact->job_title) }}" maxlength="120"></div>
            <div class="col-md-6"><label class="form-label" for="company">Company</label><input class="form-control" id="company" name="company" list="company-list" value="{{ old('company', $contact->company?->name) }}" maxlength="160"><datalist id="company-list">@foreach($companies as $name)<option value="{{ $name }}">@endforeach</datalist><div class="form-text">An existing company is matched by name; a new one is created.</div></div>
            <div class="col-md-6"><label class="form-label" for="country">Country</label><select class="form-select" id="country" name="country"><option value="">Not set</option>@foreach($countries as $code => $label)<option value="{{ $code }}" @selected(old('country', $contact->country) === $code)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label" for="owner_id">Owner</label><select class="form-select @error('owner_id') is-invalid @enderror" id="owner_id" name="owner_id"><option value="">Unassigned</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected((string) old('owner_id', $contact->owner_id) === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>@error('owner_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        </div>
    </div>
    <div class="panel-body border-top d-flex gap-2">
        <button class="btn btn-primary btn-sm" type="submit">Save contact</button>
        <a class="btn btn-outline-secondary btn-sm" href="{{ $contact->exists ? route('contacts.show', $contact) : route('contacts.index') }}">Cancel</a>
    </div>
</form>
@endsection
