@extends('layouts.app')
@section('title', $company->name)

@section('content')
@php($canAct = auth()->user()->canAct())
<a class="fs-sm text-muted-2" href="{{ route('companies.index') }}"><i class="bi bi-arrow-left"></i> All companies</a>
<x-page-head :title="$company->name" :sub="$company->domain">
    @if($canAct)
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('companies.edit', $company) }}">Edit</a>
        <form method="post" action="{{ route('companies.destroy', $company) }}" data-confirm="{{ $company->name }} will be deleted. Its contacts and deals are kept." data-confirm-title="Delete company?" data-confirm-ok="Delete">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Delete</button></form>
    @endif
</x-page-head>

<div class="row g-3">
    <div class="col-xl-5">
        <section class="panel">
            <div class="panel-head"><h2>Details</h2></div>
            <dl class="kv panel-body mb-0">
                <dt>Domain</dt><dd>{{ $company->domain ?? '—' }}</dd>
                <dt>Industry</dt><dd>{{ $company->industry ?? '—' }}</dd>
                <dt>Country</dt><dd>{{ $company->country ?? '—' }}</dd>
                <dt>Owner</dt><dd>{{ $company->owner?->name ?? '—' }}</dd>
                @if($company->notes)<dt>Notes</dt><dd>{{ $company->notes }}</dd>@endif
            </dl>
        </section>
    </div>
    <div class="col-xl-7">
        <section class="panel panel-flush mb-3">
            <div class="panel-head"><h2>Contacts</h2><span class="sub">{{ $company->contacts->count() }}</span></div>
            @forelse($company->contacts as $c)
                <a class="d-flex justify-content-between p-3 border-bottom text-decoration-none" href="{{ route('contacts.show', $c) }}"><span>{{ $c->fullName() }}<span class="cell-sub">{{ $c->job_title ?? $c->email }}</span></span></a>
            @empty
                <div class="empty"><i class="bi bi-person"></i>No contacts at this company yet.</div>
            @endforelse
        </section>
        <section class="panel panel-flush">
            <div class="panel-head"><h2>Deals</h2><span class="sub">{{ $company->deals->count() }}</span></div>
            @forelse($company->deals as $d)
                <a class="d-flex justify-content-between p-3 border-bottom text-decoration-none" href="{{ route('deals.show', $d) }}"><span>{{ $d->name }}<span class="cell-sub">{{ $d->stage->name }}</span></span><span class="num">{{ \App\Support\Money::format($d->amount_cents, $d->currency) }}</span></a>
            @empty
                <div class="empty"><i class="bi bi-briefcase"></i>No deals yet.</div>
            @endforelse
        </section>
    </div>
</div>
@endsection
