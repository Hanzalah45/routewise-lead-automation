@extends('layouts.app')
@section('title', 'Import result')

@section('content')
<a class="fs-sm text-muted-2" href="{{ route('leads.import') }}"><i class="bi bi-arrow-left"></i> Import or export</a>
<x-page-head title="4. Import result" :sub="$import->filename.' · started by '.($import->user?->name ?? 'a removed user').' · '.$import->created_at->format('j M Y, H:i')"/>

@if($import->status === 'failed')
    <div class="demo-banner" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div><strong>The import did not finish.</strong> {{ $import->fatal }} Leads saved before it stopped are kept. Run the file again: rows that were already saved are not created twice.</div></div>
@elseif(in_array($import->status, ['queued', 'running'], true))
    <div class="demo-banner" role="status"><i class="bi bi-hourglass-split"></i><div><strong>{{ $import->status === 'queued' ? 'Waiting for the queue worker.' : 'Importing.' }}</strong> {{ $import->processed_rows }} of {{ $import->total_rows }} rows done so far. Reload this page to see progress. If it stays queued, the queue worker is not running (<span class="mono">php artisan queue:work</span>).</div></div>
@else
    <div class="demo-banner" role="status"><i class="bi bi-check-circle-fill"></i><div><strong>Import finished.</strong> Every row is accounted for below.</div></div>
@endif

<div class="kpis" style="grid-template-columns:repeat(auto-fit,minmax(170px,1fr))">
    <div class="kpi"><div class="label">Created</div><div class="value">{{ $import->created_count }}</div></div>
    <div class="kpi"><div class="label">Updated</div><div class="value">{{ $import->updated_count }}</div></div>
    <div class="kpi"><div class="label">Skipped</div><div class="value">{{ $import->skipped_count }}</div></div>
    <div class="kpi"><div class="label">Failed</div><div class="value">{{ $import->failed_count }}</div></div>
    <div class="kpi"><div class="label">Rows in the file</div><div class="value">{{ $import->total_rows }}</div></div>
</div>

<div class="d-flex gap-2 flex-wrap">
    @if($import->errors_path)<a class="btn btn-primary btn-sm" href="{{ route('leads.import.problems', $import) }}">Download the skipped and failed rows</a>@endif
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('leads.index') }}">See the leads</a>
    <a class="btn btn-outline-secondary btn-sm" href="{{ route('leads.import') }}">Import another file</a>
</div>
@endsection
