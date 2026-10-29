@extends('layouts.app')
@section('title', $automation->exists ? 'Edit automation' : 'New automation')

@section('content')
@php
    $conditions = old('conditions', $automation->conditions ?? []);
    $actions = old('actions', $automation->actions ?? []);
@endphp
<a class="fs-sm text-muted-2" href="{{ route('automations.index') }}"><i class="bi bi-arrow-left"></i> Automations</a>
<x-page-head :title="$automation->exists ? 'Edit '.$automation->name : 'New automation'" sub="Pick what starts it, optionally narrow it down, then say what it does."/>

@if($errors->any())<div class="demo-banner" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div>{{ $errors->first() }}</div></div>@endif

<form method="post" action="{{ $automation->exists ? route('automations.update', $automation) : route('automations.store') }}" class="panel" novalidate>
    @csrf @if($automation->exists) @method('PUT') @endif
    <div class="panel-body" style="max-width:60rem">
        <div class="row g-3 mb-4">
            <div class="col-md-6"><label class="form-label" for="name">Name</label><input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name', $automation->name) }}" maxlength="120" required></div>
            <div class="col-md-6"><label class="form-label" for="trigger">When this happens</label>
                <select class="form-select" id="trigger" name="trigger">@foreach(\App\Models\Automation::TRIGGERS as $key => $label)<option value="{{ $key }}" @selected(old('trigger', $automation->trigger) === $key)>{{ $label }}</option>@endforeach</select></div>
        </div>

        <h2 class="fs-6">Only if <span class="text-muted-2 fw-normal">(optional, all must hold)</span></h2>
        <p class="fs-sm text-muted-2">Lead facts go with the lead triggers; deal facts go with the deal trigger.</p>
        @for($i = 0; $i < \App\Models\Automation::MAX_CONDITIONS; $i++)
            @php($c = $conditions[$i] ?? [])
            <div class="row g-2 mb-2">
                <div class="col-md-5"><label class="visually-hidden" for="cf{{ $i }}">Fact {{ $i + 1 }}</label>
                    <select class="form-select form-select-sm" id="cf{{ $i }}" name="conditions[{{ $i }}][field]"><option value="">No condition</option>
                        @foreach(\App\Models\Automation::FIELDS as $group => $fields)<optgroup label="{{ ucfirst($group) }} facts">@foreach($fields as $key => $label)<option value="{{ $key }}" @selected(($c['field'] ?? '') === $key)>{{ $label }}</option>@endforeach</optgroup>@endforeach
                    </select></div>
                <div class="col-md-3"><label class="visually-hidden" for="co{{ $i }}">Operator {{ $i + 1 }}</label><select class="form-select form-select-sm" id="co{{ $i }}" name="conditions[{{ $i }}][op]">@foreach(\App\Models\Automation::OPERATORS as $key => $label)<option value="{{ $key }}" @selected(($c['op'] ?? 'eq') === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="visually-hidden" for="cv{{ $i }}">Value {{ $i + 1 }}</label><input class="form-control form-control-sm @error('conditions.'.$i.'.value') is-invalid @enderror" id="cv{{ $i }}" name="conditions[{{ $i }}][value]" value="{{ $c['value'] ?? '' }}" maxlength="80" placeholder="Value"></div>
            </div>
        @endfor

        <h2 class="fs-6 mt-4">Then do <span class="text-muted-2 fw-normal">(in order)</span></h2>
        @for($i = 0; $i < \App\Models\Automation::MAX_ACTIONS; $i++)
            @php($a = $actions[$i] ?? [])
            <div class="border rounded-3 p-3 mb-2">
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label" for="at{{ $i }}">Action {{ $i + 1 }}</label>
                        <select class="form-select form-select-sm" id="at{{ $i }}" name="actions[{{ $i }}][type]"><option value="">No action</option>@foreach(\App\Models\Automation::ACTIONS as $key => $label)<option value="{{ $key }}" @selected(($a['type'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></div>
                    <div class="col-md-8"><label class="form-label" for="ab{{ $i }}">Text (task or note)</label><input class="form-control form-control-sm" id="ab{{ $i }}" name="actions[{{ $i }}][body]" value="{{ $a['body'] ?? '' }}" maxlength="500" placeholder="For example: Call this lead and offer a demo"></div>
                    <div class="col-md-4"><label class="form-label" for="ah{{ $i }}">Task due in (hours)</label><input class="form-control form-control-sm" id="ah{{ $i }}" type="number" min="1" max="720" name="actions[{{ $i }}][due_in_hours]" value="{{ $a['due_in_hours'] ?? 24 }}"></div>
                    <div class="col-md-4"><label class="form-label" for="ao{{ $i }}">Owner (to assign)</label><select class="form-select form-select-sm" id="ao{{ $i }}" name="actions[{{ $i }}][owner_id]"><option value="">Choose</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected((string) ($a['owner_id'] ?? '') === (string) $o->id)>{{ $o->name }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label" for="as{{ $i }}">Stage (to move to)</label><select class="form-select form-select-sm" id="as{{ $i }}" name="actions[{{ $i }}][stage_id]"><option value="">Choose</option>@foreach($stages as $s)<option value="{{ $s->id }}" @selected((string) ($a['stage_id'] ?? '') === (string) $s->id)>{{ $s->name }}</option>@endforeach</select></div>
                </div>
            </div>
        @endfor

        <div class="form-check form-switch mt-4"><input class="form-check-input" type="checkbox" role="switch" id="enabled" name="enabled" value="1" @checked(old('enabled', $automation->enabled))><label class="form-check-label" for="enabled">Turned on</label></div>
    </div>
    <div class="panel-body border-top d-flex gap-2"><button class="btn btn-primary btn-sm" type="submit">Save automation</button><a class="btn btn-outline-secondary btn-sm" href="{{ route('automations.index') }}">Cancel</a></div>
</form>
@endsection
