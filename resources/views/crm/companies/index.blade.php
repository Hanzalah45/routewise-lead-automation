@extends('layouts.app')
@section('title', 'Companies')

@section('content')
@php($canAct = auth()->user()->canAct())
<x-page-head title="Companies" sub="Organisations your contacts and deals belong to. A company is matched by name or web domain, so it is never created twice.">
    @if($canAct)<a class="btn btn-primary btn-sm" href="{{ route('companies.create') }}"><i class="bi bi-plus-lg me-1"></i>Add company</a>@endif
</x-page-head>

<section class="panel panel-flush">
    <form method="get" class="filter-bar" data-autosubmit>
        <input type="search" name="q" class="form-control" placeholder="Name, domain, industry" value="{{ request('q') }}" aria-label="Search companies">
        <button class="btn btn-primary btn-sm">Apply</button>
        @if(request('q'))<a href="{{ route('companies.index') }}" class="btn btn-link btn-sm">Clear</a>@endif
    </form>
    <div class="table-scroll">
    <table class="table table-clean table-hover align-middle">
        <thead><tr><th>Company</th><th>Industry</th><th class="text-end">Contacts</th><th class="text-end">Deals</th><th>Owner</th></tr></thead>
        <tbody>
        @forelse($companies as $c)
            <tr class="row-link" data-href="{{ route('companies.show', $c) }}">
                <td><a class="cell-main" href="{{ route('companies.show', $c) }}">{{ $c->name }}</a><span class="cell-sub">{{ $c->domain ?? 'No domain' }}</span></td>
                <td>{{ $c->industry ?? '—' }}</td>
                <td class="text-end num">{{ $c->contacts_count }}</td>
                <td class="text-end num">{{ $c->deals_count }}</td>
                <td>{{ $c->owner?->name ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="empty"><i class="bi bi-buildings"></i>{{ $total === 0 ? 'No companies yet. They appear when a lead with a company name is saved, or add one yourself.' : 'No companies match.' }}</div></td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @if($companies->hasPages())<div class="p-3 border-top">{{ $companies->links() }}</div>@endif
</section>
@endsection
