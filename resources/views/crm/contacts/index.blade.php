@extends('layouts.app')
@section('title', 'Contacts')

@section('content')
@php($canAct = auth()->user()->canAct())
<x-page-head title="Contacts" sub="People in your CRM. Leads that pass intake are saved here automatically.">
    @if($canAct)
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('contacts.import') }}"><i class="bi bi-upload me-1"></i>Import / export</a>
        <a class="btn btn-primary btn-sm" href="{{ route('contacts.create') }}"><i class="bi bi-plus-lg me-1"></i>Add contact</a>
    @endif
</x-page-head>

<section class="panel panel-flush">
    <form method="get" class="filter-bar" data-autosubmit>
        <input type="search" name="q" class="form-control" placeholder="Name, email, phone, company" value="{{ request('q') }}" aria-label="Search contacts">
        <select name="owner" class="form-select" aria-label="Owner"><option value="">Any owner</option><option value="none" @selected(request('owner') === 'none')>Unassigned</option>@foreach($owners as $o)<option value="{{ $o->id }}" @selected(request('owner') == $o->id)>{{ $o->name }}</option>@endforeach</select>
        <button class="btn btn-primary btn-sm">Apply</button>
        @if(request()->hasAny(['q', 'owner']))<a href="{{ route('contacts.index') }}" class="btn btn-link btn-sm">Clear</a>@endif
    </form>
    <div class="table-scroll">
    <table class="table table-clean table-hover align-middle">
        <thead><tr><th>Contact</th><th>Company</th><th>Owner</th><th>Source</th><th class="text-end">Added</th></tr></thead>
        <tbody>
        @forelse($contacts as $c)
            <tr class="row-link" data-href="{{ route('contacts.show', $c) }}">
                <td><div class="owner-cell"><span class="avatar">{{ $c->initials() }}</span><div><a class="cell-main" href="{{ route('contacts.show', $c) }}">{{ $c->fullName() }}</a><span class="cell-sub">{{ $c->email ?? 'No email' }}@if($c->job_title) · {{ $c->job_title }}@endif</span></div></div></td>
                <td>{{ $c->company?->name ?? '—' }}</td>
                <td>{{ $c->owner?->name ?? '—' }}</td>
                <td><span class="tag">{{ $c->source ?? 'manual' }}</span></td>
                <td class="text-end text-muted-2 fs-sm">{{ $c->created_at->diffForHumans() }}</td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="empty"><i class="bi bi-person-lines-fill"></i>{{ $total === 0 ? 'No contacts yet. They appear here when a lead is saved, or add one yourself.' : 'No contacts match.' }}</div></td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @if($contacts->hasPages())<div class="p-3 border-top">{{ $contacts->links() }}</div>@endif
</section>
@endsection
