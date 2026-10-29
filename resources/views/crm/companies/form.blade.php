@extends('layouts.app')
@section('title', $company->exists ? 'Edit company' : 'Add company')

@section('content')
<x-page-head :title="$company->exists ? 'Edit '.$company->name : 'Add company'" sub="A web domain is unique in your workspace."/>

<form method="post" action="{{ $company->exists ? route('companies.update', $company) : route('companies.store') }}" class="panel" novalidate>
    @csrf @if($company->exists) @method('PUT') @endif
    <div class="panel-body">
        <div class="row g-3" style="max-width:56rem">
            <div class="col-md-6"><label class="form-label" for="name">Name</label><input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $company->name) }}" required maxlength="160">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="domain">Web domain</label><input class="form-control @error('domain') is-invalid @enderror" id="domain" name="domain" value="{{ old('domain', $company->domain) }}" placeholder="example.com" maxlength="190">@error('domain')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="industry">Industry</label><input class="form-control" id="industry" name="industry" value="{{ old('industry', $company->industry) }}" maxlength="80"></div>
            <div class="col-md-6"><label class="form-label" for="country">Country</label><select class="form-select" id="country" name="country"><option value="">Not set</option>@foreach($countries as $code => $label)<option value="{{ $code }}" @selected(old('country', $company->country) === $code)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label" for="owner_id">Owner</label><select class="form-select @error('owner_id') is-invalid @enderror" id="owner_id" name="owner_id"><option value="">Unassigned</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected((string) old('owner_id', $company->owner_id) === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>@error('owner_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><label class="form-label" for="notes">Notes</label><textarea class="form-control" id="notes" name="notes" rows="3" maxlength="2000">{{ old('notes', $company->notes) }}</textarea></div>
        </div>
    </div>
    <div class="panel-body border-top d-flex gap-2">
        <button class="btn btn-primary btn-sm" type="submit">Save company</button>
        <a class="btn btn-outline-secondary btn-sm" href="{{ $company->exists ? route('companies.show', $company) : route('companies.index') }}">Cancel</a>
    </div>
</form>
@endsection
