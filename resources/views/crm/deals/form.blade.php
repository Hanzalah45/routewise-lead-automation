@extends('layouts.app')
@section('title', $deal->exists ? 'Edit deal' : 'New deal')

@section('content')
<x-page-head :title="$deal->exists ? 'Edit '.$deal->name : 'New deal'" sub="Amounts are stored per currency and never converted."/>

<form method="post" action="{{ $deal->exists ? route('deals.update', $deal) : route('deals.store') }}" class="panel" novalidate>
    @csrf @if($deal->exists) @method('PUT') @endif
    <div class="panel-body">
        <div class="row g-3" style="max-width:56rem">
            <div class="col-12"><label class="form-label" for="name">Deal name</label><input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $deal->name) }}" required maxlength="160">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4"><label class="form-label" for="amount">Amount</label><input class="form-control @error('amount') is-invalid @enderror" id="amount" name="amount" inputmode="decimal" value="{{ old('amount', $deal->amount_cents !== null ? number_format($deal->amount_cents / 100, $deal->amount_cents % 100 === 0 ? 0 : 2, '.', '') : '') }}" placeholder="12500">@error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4"><label class="form-label" for="currency">Currency</label><select class="form-select" id="currency" name="currency">@foreach(\App\Models\Deal::CURRENCIES as $cur)<option value="{{ $cur }}" @selected(old('currency', $deal->currency ?: 'USD') === $cur)>{{ $cur }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="amount_status">This amount is</label><select class="form-select @error('amount_status') is-invalid @enderror" id="amount_status" name="amount_status"><option value="estimated" @selected(old('amount_status', $deal->amount_status ?? 'estimated') === 'estimated')>Estimated</option><option value="confirmed" @selected(old('amount_status', $deal->amount_status) === 'confirmed')>Confirmed</option></select><div class="form-text">Leave the amount empty to keep it Not set. Choose Confirmed only for a figure that is agreed.</div>@error('amount_status')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4"><label class="form-label" for="expected_close_on">Expected close</label><input class="form-control @error('expected_close_on') is-invalid @enderror" id="expected_close_on" type="date" name="expected_close_on" value="{{ old('expected_close_on', $deal->expected_close_on?->format('Y-m-d')) }}">@error('expected_close_on')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="stage_id">Stage</label><select class="form-select @error('stage_id') is-invalid @enderror" id="stage_id" name="stage_id">@foreach($pipeline->stages as $s)<option value="{{ $s->id }}" @selected((string) old('stage_id', $deal->stage_id ?? $pipeline->stages->firstWhere('kind', 'open')?->id) === (string) $s->id)>{{ $s->name }}</option>@endforeach</select>@error('stage_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="owner_id">Owner</label><select class="form-select @error('owner_id') is-invalid @enderror" id="owner_id" name="owner_id"><option value="">Unassigned</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected((string) old('owner_id', $deal->owner_id) === (string) $o->id)>{{ $o->name }}</option>@endforeach</select>@error('owner_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="contact_id">Contact</label><select class="form-select @error('contact_id') is-invalid @enderror" id="contact_id" name="contact_id"><option value="">None</option>@foreach($contacts as $c)<option value="{{ $c->id }}" @selected((string) old('contact_id', $deal->contact_id) === (string) $c->id)>{{ $c->fullName() }}{{ $c->email ? ' · '.$c->email : '' }}</option>@endforeach</select>@error('contact_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label" for="company_id">Company</label><select class="form-select @error('company_id') is-invalid @enderror" id="company_id" name="company_id"><option value="">None</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected((string) old('company_id', $deal->company_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach</select>@error('company_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><label class="form-label" for="lost_reason">Reason, if lost <span class="text-muted-2">(optional)</span></label><input class="form-control" id="lost_reason" name="lost_reason" maxlength="190" value="{{ old('lost_reason', $deal->lost_reason) }}"></div>
        </div>
    </div>
    <div class="panel-body border-top d-flex gap-2">
        <button class="btn btn-primary btn-sm" type="submit">Save deal</button>
        <a class="btn btn-outline-secondary btn-sm" href="{{ $deal->exists ? route('deals.show', $deal) : route('deals.index') }}">Cancel</a>
    </div>
</form>
@endsection
