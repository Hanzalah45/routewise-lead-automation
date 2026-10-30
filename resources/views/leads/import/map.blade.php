@extends('layouts.app')
@section('title', 'Choose columns')

@section('content')
<a class="fs-sm text-muted-2" href="{{ route('leads.import') }}"><i class="bi bi-arrow-left"></i> Import or export</a>
<x-page-head title="2. Choose the columns" :sub="$import->filename.' · '.$import->total_rows.' rows. Tell Routewise which column holds which field. A first guess is filled in; correct it where needed.'"/>

@php($mapping = old('mapping', $import->mapping ?? []))
@php($options = old() ? ['duplicates' => old('duplicates'), 'owner_id' => old('owner_id'), 'temperature' => old('temperature')] : ($import->options ?? []))
<form method="post" action="{{ route('leads.import.mapping', $import) }}" novalidate>
    @csrf
    @error('mapping')<div class="demo-banner mb-3" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div>{{ $message }}</div></div>@enderror

    <div class="row g-3">
        <div class="col-xl-6">
            <section class="panel">
                <div class="panel-head"><h2>Lead fields</h2><span class="sub">Needed: a name, and an email or a phone</span></div>
                <div class="panel-body d-grid gap-2">
                    @foreach(\App\Models\LeadImport::TARGETS as $target => $label)
                        <div class="row g-2 align-items-center">
                            <label class="col-5 form-label mb-0" for="m-{{ $target }}">{{ $label }}</label>
                            <div class="col-7"><select class="form-select form-select-sm" id="m-{{ $target }}" name="mapping[{{ $target }}]"><option value="">Not in the file</option>@foreach($import->headers as $h)<option value="{{ $h }}" @selected(($mapping[$target] ?? null) === $h)>{{ $h }}</option>@endforeach</select></div>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
        <div class="col-xl-6">
            <section class="panel mb-3">
                <div class="panel-head"><h2>If a person is already a lead</h2></div>
                <div class="panel-body">
                    @foreach(\App\Models\LeadImport::POLICIES as $key => $label)
                        <div class="form-check mb-1"><input class="form-check-input" type="radio" name="duplicates" id="d-{{ $key }}" value="{{ $key }}" @checked(($options['duplicates'] ?? 'skip') === $key)><label class="form-check-label" for="d-{{ $key }}">{{ $label }}</label></div>
                    @endforeach
                    <div class="form-text mt-2">A person counts as already a lead when the email or the phone number matches. Nothing already on a lead is ever overwritten.</div>
                </div>
            </section>
            <section class="panel mb-3">
                <div class="panel-head"><h2>For every new lead</h2></div>
                <div class="panel-body d-grid gap-3">
                    <div><label class="form-label" for="owner_id">Owner</label><select class="form-select" id="owner_id" name="owner_id"><option value="">Choose by the routing rules</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected((string) ($options['owner_id'] ?? '') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select><div class="form-text">An owner email column in the file wins over this.</div></div>
                    <div><label class="form-label" for="temperature">Temperature</label><select class="form-select" id="temperature" name="temperature"><option value="">Not set: show the calculated tier</option>@foreach(['hot', 'warm', 'cold'] as $t)<option value="{{ $t }}" @selected(($options['temperature'] ?? null) === $t)>{{ ucfirst($t) }}</option>@endforeach</select></div>
                </div>
            </section>
        </div>
    </div>

    <section class="panel panel-flush mt-3 mb-3">
        <div class="panel-head"><h2>The first rows of your file</h2></div>
        <div class="table-scroll"><table class="table table-clean">
            <thead><tr><th>Line</th>@foreach($import->headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
            <tbody>@foreach($preview as $line => $row)<tr><td class="num">{{ $line }}</td>@foreach($import->headers as $h)<td>{{ \Illuminate\Support\Str::limit($row[$h] ?? '', 40) }}</td>@endforeach</tr>@endforeach</tbody>
        </table></div>
    </section>

    <button class="btn btn-primary btn-sm" type="submit">Check the file</button>
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('leads.import') }}">Cancel</a>
</form>
@endsection
