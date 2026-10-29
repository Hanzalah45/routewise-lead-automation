@extends('layouts.app')
@section('title', 'Import contacts')

@section('content')
@php($result = session('import_result'))
<a class="fs-sm text-muted-2" href="{{ route('contacts.index') }}"><i class="bi bi-arrow-left"></i> All contacts</a>
<x-page-head title="Import contacts" sub="Upload a CSV file. Contacts are matched by email: existing ones are updated, new ones are created."/>

@if($result)
    @if($result['fatal'])
        <div class="demo-banner" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div><strong>Nothing was imported.</strong> {{ $result['fatal'] }}</div></div>
    @else
        <div class="demo-banner" role="status"><i class="bi bi-check-circle-fill"></i><div><strong>Import finished.</strong> {{ $result['created'] }} created, {{ $result['updated'] }} updated, {{ $result['skipped'] }} skipped.</div></div>
        @if($result['errors'])
            <section class="panel panel-flush mb-3">
                <div class="panel-head"><h2>Skipped rows</h2><span class="sub">Fix these lines and import again. Rows that were fine are already saved.</span></div>
                <table class="table table-clean"><thead><tr><th>Line</th><th>Reason</th></tr></thead><tbody>@foreach($result['errors'] as $e)<tr><td class="num">{{ $e['line'] }}</td><td>{{ $e['message'] }}</td></tr>@endforeach</tbody></table>
            </section>
        @endif
    @endif
@endif

<div class="row g-3">
    <div class="col-xl-6">
        <section class="panel">
            <div class="panel-head"><h2>Upload</h2></div>
            <form method="post" action="{{ route('contacts.import.store') }}" enctype="multipart/form-data" class="panel-body" novalidate>
                @csrf
                <label class="form-label" for="file">CSV file</label>
                <input class="form-control mb-3 @error('file') is-invalid @enderror" id="file" type="file" name="file" accept=".csv,text/csv" required>
                @error('file')<div class="invalid-feedback d-block mb-3">{{ $message }}</div>@enderror
                <button class="btn btn-primary btn-sm" type="submit">Import</button>
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('contacts.export') }}">Export current contacts</a>
            </form>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="panel">
            <div class="panel-head"><h2>File format</h2></div>
            <div class="panel-body fs-sm">
                <p>The first row is a header. <b>email</b> is required on every row. Other columns are optional:</p>
                <p class="mono">{{ implode(', ', $columns) }}</p>
                <ul class="mb-0">
                    <li>Up to {{ $maxRows }} rows and 1 MB per file.</li>
                    <li>A blank cell leaves an existing value unchanged.</li>
                    <li>Country is a two-letter code such as US or DE.</li>
                    <li>A company is matched by name or created.</li>
                </ul>
            </div>
        </section>
    </div>
</div>
@endsection
