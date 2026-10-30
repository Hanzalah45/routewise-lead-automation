@extends('layouts.app')
@section('title', 'Pipeline report')

@section('content')
@php($r = $report)
<x-page-head title="Pipeline report" sub="What is in the pipeline, what has closed, and where deals are stuck. Amounts are summed per currency and never converted.">
    <form method="get" class="d-flex gap-2 align-items-center">
        <label class="fs-sm text-muted-2" for="days">Period</label>
        <select class="form-select form-select-sm" id="days" name="days" onchange="this.form.submit()">@foreach($periods as $d => $label)<option value="{{ $d }}" @selected($r['days'] === $d)>{{ $label }}</option>@endforeach</select>
        <noscript><button class="btn btn-outline-secondary btn-sm" type="submit">Apply</button></noscript>
    </form>
</x-page-head>

<div class="kpis" style="grid-template-columns:repeat(auto-fit,minmax(210px,1fr))">
    <div class="kpi"><div class="label">Open deals</div><div class="value">{{ $r['open']['count'] }}</div><div class="note">@include('crm.partials.money-split', ['value' => $r['open']['value']])</div></div>
    <div class="kpi"><div class="label">Weighted by stage probability (open deals)</div><div class="value fs-5">@include('crm.partials.money-list', ['totals' => $r['open']['weighted']])</div><div class="note">Not a prediction. See the note below.</div></div>
    <div class="kpi"><div class="label">Win rate, {{ strtolower($periods[$r['days']]) }}</div><div class="value">{{ $r['results']['winRate'] === null ? '—' : $r['results']['winRate'].'%' }}</div><div class="note">{{ $r['results']['won'] }} won, {{ $r['results']['lost'] }} lost</div></div>
    <div class="kpi"><div class="label">Won revenue</div><div class="value fs-5">@include('crm.partials.money-split', ['value' => $r['results']['wonValue']])</div><div class="note">{{ $r['results']['avgDaysToWin'] === null ? 'No won deals yet' : 'About '.$r['results']['avgDaysToWin'].' days from creation to won' }}</div></div>
</div>

<div class="row g-3 mb-3">
    <div class="col-xl-6">
        <section class="panel panel-flush h-100">
            <div class="panel-head"><h2>Open pipeline by stage</h2></div>
            <div class="table-scroll"><table class="table table-clean align-middle">
                <thead><tr><th>Stage</th><th class="text-end">Deals</th><th class="text-end">Probability</th><th class="text-end">Value</th></tr></thead>
                <tbody>@forelse($r['open']['stages'] as $s)<tr><td>{{ $s['name'] }}</td><td class="text-end num">{{ $s['count'] }}</td><td class="text-end num">{{ $s['probability'] }}%</td><td class="text-end">@include('crm.partials.money-split', ['value' => $s['value']])</td></tr>
                @empty<tr><td colspan="4"><div class="empty"><i class="bi bi-kanban"></i>No open deals.</div></td></tr>@endforelse</tbody>
            </table></div>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="panel panel-flush h-100">
            <div class="panel-head"><h2>Forecast by expected close date</h2><span class="sub">Open deals only</span></div>
            <div class="table-scroll"><table class="table table-clean align-middle">
                <thead><tr><th>When</th><th class="text-end">Deals</th><th class="text-end">Value</th><th class="text-end">Weighted</th></tr></thead>
                <tbody>@forelse($r['forecast'] as $f)<tr><td>{{ $f['label'] }}</td><td class="text-end num">{{ $f['count'] }}</td><td class="text-end">@include('crm.partials.money-split', ['value' => $f['value']])</td><td class="text-end">@include('crm.partials.money-list', ['totals' => $f['weighted']])</td></tr>
                @empty<tr><td colspan="4"><div class="empty"><i class="bi bi-calendar3"></i>No open deals.</div></td></tr>@endforelse</tbody>
            </table></div>
        </section>
    </div>
</div>

<section class="panel panel-flush mb-3">
    <div class="panel-head"><h2>Which sources become won deals</h2><span class="sub">By the source recorded on the deal's contact</span></div>
    <div class="table-scroll"><table class="table table-clean align-middle">
        <thead><tr><th>Source</th><th class="text-end">Deals created</th><th class="text-end">Won</th><th class="text-end">Lost</th><th class="text-end">Win rate</th><th class="text-end">Won value</th></tr></thead>
        <tbody>@forelse($r['bySource'] as $s)<tr><td>{{ $s['source'] }}</td><td class="text-end num">{{ $s['created'] }}</td><td class="text-end num">{{ $s['won'] }}</td><td class="text-end num">{{ $s['lost'] }}</td><td class="text-end num">{{ $s['winRate'] === null ? '—' : $s['winRate'].'%' }}</td><td class="text-end">@include('crm.partials.money-split', ['value' => $s['wonValue']])</td></tr>
        @empty<tr><td colspan="6"><div class="empty"><i class="bi bi-diagram-3"></i>No deals in this period.</div></td></tr>@endforelse</tbody>
    </table></div>
</section>

<div class="row g-3 mb-3">
    <div class="col-xl-6">
        <section class="panel panel-flush h-100">
            <div class="panel-head"><h2>By owner</h2></div>
            <div class="table-scroll"><table class="table table-clean align-middle">
                <thead><tr><th>Owner</th><th class="text-end">Open</th><th class="text-end">Open value</th><th class="text-end">Won</th><th class="text-end">Won value</th></tr></thead>
                <tbody>@forelse($r['byOwner'] as $o)<tr><td>{{ $o['owner'] }}</td><td class="text-end num">{{ $o['open'] }}</td><td class="text-end">@include('crm.partials.money-split', ['value' => $o['openValue']])</td><td class="text-end num">{{ $o['won'] }}</td><td class="text-end">@include('crm.partials.money-split', ['value' => $o['wonValue']])</td></tr>
                @empty<tr><td colspan="5"><div class="empty"><i class="bi bi-people"></i>No deals yet.</div></td></tr>@endforelse</tbody>
            </table></div>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="panel panel-flush h-100">
            <div class="panel-head"><h2>Stalled deals</h2><span class="sub">Open and untouched for {{ $stalledDays }}+ days</span></div>
            @forelse($r['stalled'] as $d)
                <a class="d-flex justify-content-between p-3 border-bottom text-decoration-none" href="{{ route('deals.show', $d) }}"><span>{{ $d->name }}<span class="cell-sub">{{ $d->stage->name }} · {{ $d->owner?->name ?? 'Unassigned' }}</span></span><span class="text-muted-2 fs-sm">{{ $d->last_touch->diffForHumans() }}</span></a>
            @empty
                <div class="empty"><i class="bi bi-check2-circle"></i>Nothing is stuck.</div>
            @endforelse
        </section>
    </div>
</div>

<div class="fs-sm text-muted-2" style="max-width:62rem"><p><b>Confirmed</b> means a person marked the amount as confirmed. <b>Estimated</b> is any other amount, including amounts saved before this was tracked. <b>Not set</b> means nobody entered an amount: those deals are counted but never added up, and never read as zero. Totals are per currency and nothing is converted.</p><p><b>Weighted</b> is each open deal's amount times its stage's win probability (Pipeline settings), summed exactly and rounded once to the cent. Those probabilities are your own estimates, so it shows the shape of the pipeline, not what will close. <b>Won revenue</b> is separate: it adds up only deals that were actually moved to a won stage in the period. With only a few deals these figures are not statistically meaningful.</p></div>
@endsection
