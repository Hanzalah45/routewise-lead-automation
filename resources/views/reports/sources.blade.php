@extends('layouts.app')
@section('title', 'Source report')

@section('content')
<x-page-head title="Source report" sub="Which source brings leads worth chasing, and how fast each one gets answered.">
    <form method="get" class="d-flex gap-2 align-items-center" data-autosubmit>
        <label class="fs-sm text-muted-2" for="days">Period</label>
        <select class="form-select form-select-sm" id="days" name="days">@foreach([7 => 'Last 7 days', 14 => 'Last 14 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $d => $label)<option value="{{ $d }}" @selected($days === $d)>{{ $label }}</option>@endforeach</select>
    </form>
</x-page-head>

<section class="panel panel-flush">
    <div class="table-scroll">
    <table class="table table-clean align-middle">
        <thead><tr><th>Source</th><th class="text-end">Received</th><th class="text-end">Qualified</th><th class="text-end">Hot</th><th class="text-end">Buying intent</th><th class="text-end">Fast track</th><th class="text-end">Saved in CRM</th><th class="text-end">Spam or duplicate</th><th class="text-end">Avg score</th><th class="text-end">Median first contact</th><th class="text-end">Within deadline</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td class="fw-medium">{{ $r['name'] }}</td>
                <td class="text-end num">{{ $r['received'] }}</td>
                <td class="text-end num">{{ $r['qualified'] }}</td>
                <td class="text-end num"><b>{{ $r['hot'] }}</b>@if($r['qualified'] > 0)<span class="cell-sub">{{ (int) round($r['hot'] / $r['qualified'] * 100) }}% of qualified</span>@endif</td>
                <td class="text-end num">{{ $r['buying'] }}</td>
                <td class="text-end num">{{ $r['fast'] }}</td>
                <td class="text-end num">{{ $r['synced'] }}</td>
                <td class="text-end num">@if($r['junk_pct'] === null)&mdash;@else<span class="tag {{ $r['junk_pct'] >= 30 ? 'bad' : '' }}">{{ $r['junk_pct'] }}%</span>@endif</td>
                <td class="text-end num">{{ $r['avg_score'] ?? '—' }}</td>
                <td class="text-end num">{{ \App\Services\Engage\SlaMetrics::human($r['median']) }}</td>
                <td class="text-end num">@if($r['met_pct'] === null)&mdash;@else<span class="tag {{ $r['met_pct'] >= 80 ? 'ok' : ($r['met_pct'] >= 50 ? 'warn' : 'bad') }}">{{ $r['met_pct'] }}%</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="11"><div class="empty"><i class="bi bi-bar-chart-line"></i>No sources yet.</div></td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</section>

<p class="fs-sm text-muted-2 mt-3">{{ $total }} lead{{ $total === 1 ? '' : 's' }} in this period. <b>Qualified</b> excludes spam, duplicates and leads without consent. <b>Buying intent</b> comes from the message reader (rule-based unless an AI provider is configured). <b>Within deadline</b> counts leads whose clock has finished or been missed. Won and lost deals are not tracked here, so this shows lead quality signals, not revenue.</p>
@endsection
