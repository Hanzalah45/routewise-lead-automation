@extends('layouts.app')
@section('title', 'Call report')

@php($dur = fn (?int $s) => $s === null ? '—' : ($s >= 3600 ? intdiv($s, 3600).' h '.intdiv($s % 3600, 60).' min' : ($s >= 60 ? intdiv($s, 60).' min '.($s % 60).' s' : $s.' s')))

@section('content')
<x-page-head title="Call report" sub="Calls the phone system reported, per lead owner. &ldquo;Answered&rdquo; is the phone system's word, not proof of a conversation.">
    <form method="get" class="d-flex gap-2 align-items-center" data-autosubmit>
        <label class="fs-sm text-muted-2" for="days">Period</label>
        <select class="form-select form-select-sm" id="days" name="days">@foreach([7 => 'Last 7 days', 14 => 'Last 14 days', 30 => 'Last 30 days', 90 => 'Last 90 days'] as $d => $label)<option value="{{ $d }}" @selected($days === $d)>{{ $label }}</option>@endforeach</select>
    </form>
</x-page-head>

<div class="kpis mb-3">
    <div class="kpi"><div class="label">Calls</div><div class="value">{{ $totals['calls'] }}</div><div class="note">finished calls on a lead</div></div>
    <div class="kpi"><div class="label">Talk time</div><div class="value fs-5">{{ $dur($totals['talk_seconds']) }}</div><div class="note">answered calls</div></div>
    <div class="kpi"><div class="label">Missed incoming</div><div class="value">{{ $totals['missed'] }}</div><div class="note">in this period</div></div>
    <div class="kpi {{ $totals['waiting'] > 0 ? 'alert' : '' }}"><div class="label">Missed, not called back</div><div class="value">{{ $totals['waiting'] }}</div><div class="note">no outgoing call since</div></div>
</div>

<section class="panel panel-flush">
    <div class="table-scroll"><table class="table table-clean align-middle">
        <thead><tr><th>Owner</th><th class="text-end">Calls</th><th class="text-end">In / out</th><th class="text-end">Answered</th><th class="text-end">Missed in</th><th class="text-end">Incoming answered</th><th class="text-end">Talk time</th><th class="text-end">Avg talk</th><th class="text-end">Median callback</th><th class="text-end">Waiting</th><th class="text-end">Scored</th><th class="text-end">Avg score</th></tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td class="fw-medium">{{ $r['owner'] }}</td>
                <td class="text-end num">{{ $r['calls'] }}</td>
                <td class="text-end num">{{ $r['inbound'] }} / {{ $r['outbound'] }}</td>
                <td class="text-end num">{{ $r['answered'] }}</td>
                <td class="text-end num">{{ $r['missed'] }}</td>
                <td class="text-end num">@if($r['answer_rate'] === null)&mdash;@else<span class="tag {{ $r['answer_rate'] >= 80 ? 'ok' : ($r['answer_rate'] >= 50 ? 'warn' : 'bad') }}">{{ $r['answer_rate'] }}%</span>@endif</td>
                <td class="text-end num">{{ $dur($r['talk_seconds']) }}</td>
                <td class="text-end num">{{ $dur($r['avg_talk']) }}</td>
                <td class="text-end num">{{ $dur($r['median_callback']) }}</td>
                <td class="text-end num">{{ $r['waiting'] }}</td>
                <td class="text-end num">{{ $r['scored'] }}</td>
                <td class="text-end num">@if($r['avg_score'] === null)&mdash;@else<span class="tag {{ $r['avg_score'] >= 75 ? 'ok' : ($r['avg_score'] >= 50 ? 'warn' : 'bad') }}">{{ $r['avg_score'] }}%</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="12"><div class="empty"><i class="bi bi-telephone"></i>No calls in this period.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
<p class="fs-sm text-muted-2 mt-3">Calls are grouped by the owner of the lead they belong to. Median callback is the time from a missed incoming call to the next outgoing call to the same lead. Calls that were never matched to a lead are not in this report.</p>
@endsection
