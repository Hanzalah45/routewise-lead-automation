@extends('layouts.app')
@section('title', 'Review import')

@section('content')
@php($a = $analysis)
@php($policy = $import->options['duplicates'] ?? 'skip')
<a class="fs-sm text-muted-2" href="{{ route('leads.import') }}"><i class="bi bi-arrow-left"></i> Import or export</a>
<x-page-head title="3. Review before importing" :sub="$import->filename.'. Nothing has been saved yet.'"/>

<div class="kpis" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr))">
    <div class="kpi"><div class="label">Rows in the file</div><div class="value">{{ $a['total'] }}</div></div>
    <div class="kpi"><div class="label">Ready to import</div><div class="value">{{ $a['ready'] }}</div><div class="note">New people with valid details</div></div>
    <div class="kpi"><div class="label">Already leads</div><div class="value">{{ $a['existing_duplicates'] }}</div><div class="note">{{ \App\Models\LeadImport::POLICIES[$policy] }}</div></div>
    <div class="kpi"><div class="label">Repeated in the file</div><div class="value">{{ $a['in_file_duplicates'] }}</div><div class="note">Only the first one is used</div></div>
    <div class="kpi"><div class="label">Will not import</div><div class="value">{{ $a['invalid'] }}</div><div class="note">Missing or invalid details</div></div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-7">
        <section class="panel panel-flush h-100">
            <div class="panel-head"><h2>How the first rows will look</h2></div>
            <div class="table-scroll"><table class="table table-clean align-middle">
                <thead><tr><th>Line</th><th>Name</th><th>Email or phone</th><th>Owner</th><th>Temp.</th><th>Check</th></tr></thead>
                <tbody>@foreach($a['sample'] as $r)
                    <tr>
                        <td class="num">{{ $r['line'] }}</td><td>{{ $r['name'] ?: '—' }}<span class="cell-sub">{{ $r['company'] }}</span></td><td>{{ $r['email'] ?: $r['phone'] ?: '—' }}</td>
                        <td>{{ $r['owner'] ?? ($owner?->name ?? 'Routing') }}</td><td>{{ ucfirst($r['temperature'] ?? ($import->options['temperature'] ?? '')) ?: 'Not set' }}</td>
                        <td>@if($r['problem'])<span class="text-danger fs-sm">{{ $r['problem'] }}</span>@else<span class="tag ok">Ready</span>@endif</td>
                    </tr>
                @endforeach</tbody>
            </table></div>
        </section>
    </div>
    <div class="col-xl-5">
        <section class="panel panel-flush h-100">
            <div class="panel-head"><h2>What needs attention</h2><span class="sub">First {{ count($a['problems']) }}</span></div>
            @forelse($a['problems'] as $p)
                <div class="p-3 border-bottom fs-sm"><b>Line {{ $p['line'] }}</b> {{ $p['message'] }}</div>
            @empty
                <div class="empty"><i class="bi bi-check2-circle"></i>No problems found.</div>
            @endforelse
        </section>
    </div>
</div>

<div class="panel"><div class="panel-body fs-sm">
    Rows that are skipped or fail are listed in a file you can download after the import, with the reason for each. Imported leads are scored and routed like any other lead,
    saved to the CRM, and no automatic message is sent to them. Plan limits still apply.
    @if($import->total_rows > 500) This file is large, so it runs in the background and needs the queue worker to be running (<span class="mono">php artisan queue:work</span>). @endif
</div></div>

<form method="post" action="{{ route('leads.import.confirm', $import) }}" class="d-flex gap-2 mt-3" data-busy="Importing">
    @csrf
    <button class="btn btn-primary btn-sm" type="submit" @disabled($a['ready'] + ($policy === 'review' ? $a['existing_duplicates'] : 0) + ($policy === 'fill_blanks' ? $a['existing_duplicates'] : 0) === 0)>Import {{ $a['ready'] }} lead{{ $a['ready'] === 1 ? '' : 's' }}</button>
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('leads.import.map', $import) }}">Change the columns</a>
</form>
@endsection
