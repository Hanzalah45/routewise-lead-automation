@extends('layouts.app')
@section('title', 'Import or export leads')

@section('content')
<a class="fs-sm text-muted-2" href="{{ route('leads.index') }}"><i class="bi bi-arrow-left"></i> All leads</a>
<x-page-head title="Import or export leads" sub="Bring leads in from a file, with a preview before anything is saved. Managers and admins can also take leads out."/>

<div class="row g-3">
    <div class="col-xl-6">
        <section class="panel mb-3">
            <div class="panel-head"><h2>1. Upload a file</h2></div>
            <form method="post" action="{{ route('leads.import.store') }}" enctype="multipart/form-data" class="panel-body" novalidate>
                @csrf
                <label class="form-label" for="file">CSV file</label>
                <input class="form-control mb-2 @error('file') is-invalid @enderror" id="file" type="file" name="file" accept=".csv,text/csv" required>
                @error('file')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <div class="form-text mb-3">Up to {{ number_format($maxRows) }} rows and 2 MB. The first row is the header. From Excel or Sheets, save the sheet as CSV. Nothing is saved until you have seen a preview and confirmed.</div>
                <button class="btn btn-primary btn-sm" type="submit">Upload and continue</button>
            </form>
        </section>

        <section class="panel panel-flush">
            <div class="panel-head"><h2>Recent imports</h2></div>
            @if($imports->isEmpty())
                <div class="empty"><i class="bi bi-upload"></i>No imports yet.</div>
            @else
                <div class="table-scroll"><table class="table table-clean align-middle">
                    <thead><tr><th>File</th><th>When</th><th>Result</th></tr></thead>
                    <tbody>@foreach($imports as $i)
                        <tr>
                            <td><a href="{{ route('leads.import.show', $i) }}">{{ $i->filename }}</a><span class="cell-sub">{{ $i->user?->name ?? 'Removed user' }} · {{ $i->total_rows }} rows</span></td>
                            <td class="text-nowrap">{{ $i->created_at->diffForHumans() }}</td>
                            <td>@if($i->status === 'done'){{ $i->created_count }} created, {{ $i->updated_count }} updated, {{ $i->skipped_count }} skipped, {{ $i->failed_count }} failed
                                @else<span class="tag {{ $i->status === 'failed' ? 'bad' : '' }}">{{ ucfirst($i->status) }}</span>@endif</td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
            @endif
        </section>
    </div>

    <div class="col-xl-6">
        <section class="panel">
            <div class="panel-head"><h2>Export leads</h2><span class="sub">Managers, admins and owners</span></div>
            @can('export')
                <form method="get" action="{{ route('leads.export') }}" class="panel-body row g-3" novalidate>
                    <div class="col-md-6"><label class="form-label" for="x-status">Status</label><select class="form-select" id="x-status" name="status"><option value="">Any</option>@foreach(\App\Models\Lead::STATUSES as $s)<option value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label" for="x-source">Source</label><select class="form-select" id="x-source" name="source"><option value="">Any</option>@foreach($sources as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label" for="x-tier">Calculated tier</label><select class="form-select" id="x-tier" name="tier"><option value="">Any</option>@foreach(['hot', 'warm', 'cold', 'spam'] as $t)<option value="{{ $t }}">{{ ucfirst($t) }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label" for="x-temp">Hand-set temperature</label><select class="form-select" id="x-temp" name="temperature"><option value="">Any</option>@foreach(['hot', 'warm', 'cold'] as $t)<option value="{{ $t }}">{{ ucfirst($t) }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label" for="x-owner">Owner</label><select class="form-select" id="x-owner" name="owner"><option value="">Any</option><option value="none">Unassigned</option>@foreach($owners as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label" for="x-from">From</label><input class="form-control" id="x-from" type="date" name="from"></div>
                    <div class="col-md-3"><label class="form-label" for="x-to">To</label><input class="form-control" id="x-to" type="date" name="to"></div>
                    <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Download CSV</button> <span class="fs-sm text-muted-2 ms-2">Only leads you may read. The customer's own message is left out.</span></div>
                </form>
            @else
                <div class="panel-body fs-sm">Exporting is limited to managers, admins and owners. Ask one of them if you need a list.</div>
            @endcan
        </section>
    </div>
</div>
@endsection
