@extends('layouts.app')
@section('title', 'Pipeline settings')

@section('content')
<a class="fs-sm text-muted-2" href="{{ route('deals.index') }}"><i class="bi bi-arrow-left"></i> Deals</a>
<x-page-head title="Pipeline settings" :sub="$pipeline->name.'. Stage names and win probabilities drive the board and the weighted totals.'"/>

<div class="row g-3">
    <div class="col-xl-8">
        <section class="panel panel-flush">
            <form method="post" action="{{ route('pipeline.update') }}" novalidate>
                @csrf @method('PUT')
                <table class="table table-clean align-middle mb-0">
                    <thead><tr><th>Stage</th><th style="width:9rem">Win probability</th><th>Deals</th><th class="text-end">Order</th></tr></thead>
                    <tbody>
                    @foreach($pipeline->stages as $s)
                        <tr>
                            <td>
                                <label class="visually-hidden" for="n-{{ $s->id }}">Name of stage {{ $loop->iteration }}</label>
                                <input class="form-control form-control-sm @error('stages.'.$s->id.'.name') is-invalid @enderror" id="n-{{ $s->id }}" name="stages[{{ $s->id }}][name]" value="{{ old('stages.'.$s->id.'.name', $s->name) }}" maxlength="60" required>
                                @if($s->kind !== 'open')<span class="tag {{ $s->kind === 'won' ? 'ok' : 'bad' }} mt-1">{{ ucfirst($s->kind) }} stage</span>@endif
                            </td>
                            <td>
                                @if($s->kind === 'open')
                                    <label class="visually-hidden" for="p-{{ $s->id }}">Win probability of {{ $s->name }}</label>
                                    <div class="input-group input-group-sm"><input class="form-control" id="p-{{ $s->id }}" type="number" min="0" max="100" name="stages[{{ $s->id }}][probability]" value="{{ old('stages.'.$s->id.'.probability', $s->probability) }}"><span class="input-group-text">%</span></div>
                                @else
                                    <span class="text-muted-2">{{ $s->probability }}% (fixed)</span>
                                @endif
                            </td>
                            <td class="num">{{ $s->deals_count }}</td>
                            <td class="text-end">
                                @if($s->kind === 'open')
                                    <button class="btn btn-outline-secondary btn-sm" type="submit" form="move-up-{{ $s->id }}" aria-label="Move {{ $s->name }} up"><i class="bi bi-arrow-up"></i></button>
                                    <button class="btn btn-outline-secondary btn-sm" type="submit" form="move-down-{{ $s->id }}" aria-label="Move {{ $s->name }} down"><i class="bi bi-arrow-down"></i></button>
                                    <button class="btn btn-outline-secondary btn-sm" type="submit" form="del-{{ $s->id }}" aria-label="Delete {{ $s->name }}"><i class="bi bi-trash"></i></button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if($errors->any())<div class="p-3 text-danger fs-sm">{{ $errors->first() }}</div>@endif
                <div class="panel-body border-top"><button class="btn btn-primary btn-sm" type="submit">Save stages</button></div>
            </form>
            @foreach($pipeline->stages->where('kind', 'open') as $s)
                <form id="move-up-{{ $s->id }}" method="post" action="{{ route('pipeline.stages.move', $s) }}">@csrf <input type="hidden" name="direction" value="up"></form>
                <form id="move-down-{{ $s->id }}" method="post" action="{{ route('pipeline.stages.move', $s) }}">@csrf <input type="hidden" name="direction" value="down"></form>
                <form id="del-{{ $s->id }}" method="post" action="{{ route('pipeline.stages.destroy', $s) }}" data-confirm="{{ $s->deals_count ? 'This stage still has deals, so it cannot be deleted.' : 'The stage will be removed.' }}" data-confirm-title="Delete {{ $s->name }}?" data-confirm-ok="Delete">@csrf @method('DELETE')</form>
            @endforeach
        </section>
    </div>
    <div class="col-xl-4">
        <section class="panel">
            <div class="panel-head"><h2>Add a stage</h2></div>
            <form method="post" action="{{ route('pipeline.stages.store') }}" class="panel-body" novalidate>
                @csrf
                <label class="form-label" for="new-name">Name</label>
                <input class="form-control mb-3" id="new-name" name="name" maxlength="60" required>
                <label class="form-label" for="new-prob">Win probability (%)</label>
                <input class="form-control mb-3" id="new-prob" type="number" min="0" max="100" name="probability" value="40" required>
                <button class="btn btn-primary btn-sm" type="submit">Add stage</button>
                <p class="fs-xs text-muted-2 mt-3 mb-0">New stages are open and appear after the last open stage, before Won and Lost. Won and Lost cannot be removed. A stage with deals cannot be deleted.</p>
            </form>
        </section>
    </div>
</div>
@endsection
