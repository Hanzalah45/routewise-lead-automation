@extends('layouts.app')
@section('title', $deal->name)

@section('content')
@php($canAct = auth()->user()->canAct())
<a class="fs-sm text-muted-2" href="{{ route('deals.index') }}"><i class="bi bi-arrow-left"></i> All deals</a>
<x-page-head :title="$deal->name" :sub="$deal->stage->name.' · '.\App\Support\Money::format($deal->amount_cents, $deal->currency)">
    @if($canAct)
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('deals.edit', $deal) }}">Edit</a>
        <form method="post" action="{{ route('deals.destroy', $deal) }}" data-confirm="This deal will be deleted." data-confirm-title="Delete deal?" data-confirm-ok="Delete">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Delete</button></form>
    @endif
</x-page-head>

<div class="row g-3">
    <div class="col-xl-5">
        <section class="panel mb-3">
            <div class="panel-head"><h2>Details</h2><span class="tag {{ ['won' => 'ok', 'lost' => 'bad', 'open' => 'info'][$deal->status] ?? '' }}">{{ ucfirst($deal->status) }}</span></div>
            <dl class="kv panel-body mb-0">
                <dt>Stage</dt><dd>{{ $deal->stage->name }} <span class="text-muted-2">({{ $deal->stage->probability }}%)</span></dd>
                <dt>Amount</dt><dd>{{ \App\Support\Money::format($deal->amount_cents, $deal->currency) }}</dd>
                <dt>Expected close</dt><dd>{{ $deal->expected_close_on?->format('j M Y') ?? '—' }}</dd>
                <dt>Contact</dt><dd>@if($deal->contact)<a href="{{ route('contacts.show', $deal->contact) }}">{{ $deal->contact->fullName() }}</a>@else — @endif</dd>
                <dt>Company</dt><dd>@if($deal->company)<a href="{{ route('companies.show', $deal->company) }}">{{ $deal->company->name }}</a>@else — @endif</dd>
                <dt>Owner</dt><dd>{{ $deal->owner?->name ?? '—' }}</dd>
                @if($deal->closed_at)<dt>Closed</dt><dd>{{ $deal->closed_at->format('j M Y, H:i') }}</dd>@endif
                @if($deal->lost_reason)<dt>Lost because</dt><dd>{{ $deal->lost_reason }}</dd>@endif
            </dl>
        </section>
        @if($canAct)
            <section class="panel">
                <div class="panel-head"><h2>Move to stage</h2></div>
                <form method="post" action="{{ route('deals.move', $deal) }}" class="panel-body" novalidate>
                    @csrf
                    <label class="form-label" for="stage_id">Stage</label>
                    <select class="form-select mb-3" id="stage_id" name="stage_id">@foreach($deal->pipeline->stages as $s)<option value="{{ $s->id }}" @selected($s->id === $deal->stage_id)>{{ $s->name }}</option>@endforeach</select>
                    <label class="form-label" for="lost_reason">Reason, if lost <span class="text-muted-2">(optional)</span></label>
                    <input class="form-control mb-3" id="lost_reason" name="lost_reason" maxlength="190">
                    <button class="btn btn-primary btn-sm" type="submit">Move</button>
                </form>
            </section>
        @endif
    </div>
    <div class="col-xl-7">
        @include('crm.partials.activities', ['subject' => $deal, 'action' => route('deals.activities.store', $deal)])
    </div>
</div>
@endsection
