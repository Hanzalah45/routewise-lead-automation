@extends('layouts.app')
@section('title', $contact->fullName())

@section('content')
@php($canAct = auth()->user()->canAct())
<a class="fs-sm text-muted-2" href="{{ route('contacts.index') }}"><i class="bi bi-arrow-left"></i> All contacts</a>
<x-page-head :title="$contact->fullName()" :sub="trim(($contact->job_title ?? '').($contact->company ? ' at '.$contact->company->name : ''))">
    @if($canAct)
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('deals.create', ['contact' => $contact->uuid]) }}"><i class="bi bi-plus-lg me-1"></i>New deal</a>
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('contacts.edit', $contact) }}">Edit</a>
        <form method="post" action="{{ route('contacts.destroy', $contact) }}" data-confirm="{{ $contact->fullName() }} will be deleted. Their deals are kept." data-confirm-title="Delete contact?" data-confirm-ok="Delete">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Delete</button></form>
    @endif
</x-page-head>

<div class="row g-3">
    <div class="col-xl-5">
        <section class="panel mb-3">
            <div class="panel-head"><h2>Details</h2></div>
            <dl class="kv panel-body mb-0">
                <dt>Email</dt><dd>{{ $contact->email ?? '—' }}</dd>
                <dt>Phone</dt><dd>{{ $contact->phone ?? '—' }}</dd>
                <dt>Company</dt><dd>@if($contact->company)<a href="{{ route('companies.show', $contact->company) }}">{{ $contact->company->name }}</a>@else — @endif</dd>
                <dt>Country</dt><dd>{{ $contact->country ?? '—' }}</dd>
                <dt>Owner</dt><dd>{{ $contact->owner?->name ?? '—' }}</dd>
                <dt>Source</dt><dd>{{ $contact->source ?? 'manual' }}</dd>
                @if(isset($contact->properties['lead_tier']))<dt>Lead score</dt><dd>{{ $contact->properties['lead_score'] ?? '' }} ({{ $contact->properties['lead_tier'] }})</dd>@endif
            </dl>
        </section>
        <section class="panel panel-flush">
            <div class="panel-head"><h2>Deals</h2><span class="sub">{{ $contact->deals->count() }}</span></div>
            @forelse($contact->deals as $d)
                <a class="d-flex justify-content-between p-3 border-bottom text-decoration-none" href="{{ route('deals.show', $d) }}"><span>{{ $d->name }}<span class="cell-sub">{{ $d->stage->name }}</span></span><span class="num">{{ \App\Support\Money::format($d->amount_cents, $d->currency) }}</span></a>
            @empty
                <div class="empty"><i class="bi bi-briefcase"></i>No deals yet.</div>
            @endforelse
        </section>
    </div>
    <div class="col-xl-7">
        @include('crm.partials.activities', ['subject' => $contact, 'action' => route('contacts.activities.store', $contact)])
    </div>
</div>
@endsection
