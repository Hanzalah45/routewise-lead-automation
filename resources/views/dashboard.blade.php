@extends('layouts.shell')
@section('title', 'Dashboard')

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $link = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $age = \App\Services\SchedulerHealth::ageSeconds();
    $series = collect($series)->values();
    $max = max(4, $series->max('total'));
    $tierFill = ['hot' => 'bg-late', 'warm' => 'bg-warn', 'cold' => 'bg-ink-3', 'spam' => 'bg-line-strong'];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="flex shrink-0 flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Dashboard</h1>
            <p class="mt-1 max-w-2xl text-[14px] text-ink-2">What came in over the last 14 days, where it went, and what needs a person. For the day's work, open <a href="{{ route('today') }}" class="text-accent hover:underline">Today</a>.</p>
        </div>
        <div class="flex flex-wrap gap-2"><a href="{{ route('leads.list', ['status' => 'attention']) }}" class="{{ $link }}">Needs attention</a><a href="{{ route('reports.sources') }}" class="{{ $link }}">Source report</a><a href="{{ route('sources.index') }}" class="{{ $link }}">Lead sources</a></div>
    </header>

    <div class="grid shrink-0 gap-3 border-t border-line px-5 py-5 sm:grid-cols-2 xl:grid-cols-4 md:px-8">
        <x-ui.stat label="Leads received, 14 days" :note="number_format($kpis['received_today']).' today'">{{ number_format($kpis['received']) }}</x-ui.stat>
        <x-ui.stat label="Hot leads, 14 days" :note="$kpis['hot_rate'].'% of qualified leads'">{{ number_format($kpis['hot']) }}</x-ui.stat>
        <x-ui.stat label="Saved to the CRM" :note="number_format($kpis['synced']).' leads saved'.($kpis['median_seconds'] !== null ? ', median '.$kpis['median_seconds'].' seconds' : '')">{{ $kpis['sync_rate'] === null ? 'No attempts yet' : $kpis['sync_rate'].'%' }}</x-ui.stat>
        <x-ui.stat label="Needs attention (all time)" :alert="$kpis['attention'] > 0"><span>{{ number_format($kpis['attention']) }}</span><x-slot:note>@foreach (['dead' => 'could not be saved to the CRM', 'retrying' => 'being retried', 'held' => 'held for no consent', 'unowned' => 'without an owner'] as $k => $text)@if ($attentionBreakdown[$k] > 0)<span class="block">{{ $attentionBreakdown[$k] }} {{ $text }}</span>@endif @endforeach</x-slot:note></x-ui.stat>
    </div>

    <section class="shrink-0 border-t border-line px-5 py-6 md:px-8" aria-label="Speed to lead">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0"><h2 class="{{ $h }}">Speed to lead</h2><p class="mt-1 max-w-3xl text-[12.5px] text-ink-3">How fast new leads get a first human contact. A missed deadline reassigns the lead and alerts the manager, by email or Slack when those are connected, otherwise only in the Outbox.</p></div>
            <div class="flex flex-wrap gap-2"><a href="{{ route('leads.list', ['sla' => 'open']) }}" class="{{ $link }}">Waiting for contact</a><a href="{{ route('engage.settings') }}" class="{{ $link }}">Response time settings</a></div>
        </div>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat label="Median first contact">{{ $sla['median_seconds'] === null ? 'No lead contacted yet' : \App\Services\Engage\SlaMetrics::human($sla['median_seconds']) }}</x-ui.stat>
            <x-ui.stat label="Within deadline">{{ $sla['met_pct'] === null ? 'No lead contacted yet' : $sla['met_pct'].'%' }}</x-ui.stat>
            <x-ui.stat label="Overdue now" :alert="$sla['open_breached'] > 0">{{ number_format($sla['open_breached']) }}</x-ui.stat>
            <x-ui.stat label="Escalated, 14 days">{{ number_format($sla['escalated']) }}</x-ui.stat>
        </div>
    </section>

    <div class="grid shrink-0 border-t border-line xl:grid-cols-[1.7fr_1fr]">
        <section class="min-w-0 px-5 py-6 md:px-8 xl:border-e xl:border-line" aria-label="Lead flow">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div><h2 class="{{ $h }}">Lead flow</h2><p class="mt-1 text-[12.5px] text-ink-3">Leads received per day, by tier</p></div>
                <ul class="flex flex-wrap gap-3 text-[12px] text-ink-2" role="list">@foreach (['hot' => 'Hot', 'warm' => 'Warm', 'cold' => 'Cold', 'spam' => 'Spam'] as $k => $text)<li class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm {{ $tierFill[$k] }}" aria-hidden="true"></span>{{ $text }}</li>@endforeach</ul>
            </div>
            {{-- Bars are plain boxes: each day's column is as tall as its share of the busiest day. The table below says the same in words. --}}
            <div class="relative mt-4 flex h-56 items-end gap-1.5 border-b border-line" role="img" aria-label="Leads received per day for the last 14 days. The busiest day had {{ number_format((int) $series->max('total')) }} {{ (int) $series->max('total') === 1 ? 'lead' : 'leads' }}.">
                @foreach ($series as $d)
                    <div class="flex h-full min-w-0 flex-1 flex-col justify-end" title="{{ $d['date']->format('j M') }}: {{ $d['total'] }} {{ $d['total'] === 1 ? 'lead' : 'leads' }}">
                        @foreach (['other' => 'spam', 'cold' => 'cold', 'warm' => 'warm', 'hot' => 'hot'] as $key => $tier)
                            @if ($d[$key] > 0)<span class="block w-full {{ $tierFill[$tier] }} {{ $loop->last ? 'rounded-t' : '' }}" style="height: {{ round($d[$key] / $max * 100, 2) }}%"></span>@endif
                        @endforeach
                    </div>
                @endforeach
                @if ((int) $series->sum('total') === 0)<p class="pointer-events-none absolute inset-0 grid place-items-center text-[13px] text-ink-3">No leads arrived in these 14 days.</p>@endif
            </div>
            <div class="mt-1 flex gap-1.5 text-[11px] text-ink-3" aria-hidden="true">@foreach ($series as $d)<span class="min-w-0 flex-1 truncate text-center">{{ $loop->index % 2 === 0 ? $d['date']->format('j M') : '' }}</span>@endforeach</div>
            <details class="mt-3"><summary class="cursor-pointer text-[13px] font-medium text-accent">Show the numbers</summary>
                <div class="mt-2 overflow-x-auto"><table class="w-full min-w-[420px] text-[13px]"><thead><tr class="border-b border-line text-start text-[12px] uppercase tracking-wide text-ink-3"><th class="py-2 text-start font-medium">Day</th><th class="py-2 text-end font-medium">Hot</th><th class="py-2 text-end font-medium">Warm</th><th class="py-2 text-end font-medium">Cold</th><th class="py-2 text-end font-medium">Spam</th><th class="py-2 text-end font-medium">Total</th></tr></thead>
                    <tbody>@foreach ($series as $d)<tr class="border-b border-line"><td class="py-1.5">{{ $d['date']->format('D j M') }}</td><td class="clock py-1.5 text-end">{{ $d['hot'] }}</td><td class="clock py-1.5 text-end">{{ $d['warm'] }}</td><td class="clock py-1.5 text-end">{{ $d['cold'] }}</td><td class="clock py-1.5 text-end">{{ $d['other'] }}</td><td class="clock py-1.5 text-end font-medium">{{ $d['total'] }}</td></tr>@endforeach</tbody></table></div>
            </details>
        </section>

        <section class="min-w-0 border-t border-line px-5 py-6 md:px-8 xl:border-t-0 xl:px-6" aria-label="Funnel">
            <h2 class="{{ $h }}">Funnel</h2><p class="mt-1 text-[12.5px] text-ink-3">Last 14 days</p>
            @php($top = max(1, $funnel[0]['value']))
            <ul class="mt-4 grid gap-3" role="list">
                @foreach ($funnel as $row)
                    <li><div class="flex items-baseline justify-between gap-3 text-[13.5px]"><span>{{ $row['label'] }}@isset($row['note'])<span class="block text-[12px] text-ink-3">{{ $row['note'] }}</span>@endisset</span><b class="clock">{{ number_format($row['value']) }}</b></div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-surface-3"><div class="h-full rounded-full {{ $loop->last ? 'bg-ok' : 'bg-accent' }}" style="width: {{ round($row['value'] / $top * 100) }}%"></div></div></li>
                @endforeach
            </ul>
            @php($tt = max(1, array_sum($tiers)))
            <h3 class="{{ $h }} mt-6">Tier mix</h3>
            <div class="mt-2 flex h-2.5 overflow-hidden rounded-full bg-surface-3" aria-hidden="true">@foreach ($tiers as $name => $count)<span class="{{ $tierFill[$name] ?? 'bg-ink-3' }}" style="width: {{ $count / $tt * 100 }}%"></span>@endforeach</div>
            <dl class="mt-2 grid grid-cols-2 gap-x-6 gap-y-1 text-[13px]">@foreach ($tiers as $name => $count)<div class="flex justify-between"><dt class="text-ink-3">{{ ucfirst($name) }}</dt><dd class="clock font-medium">{{ number_format($count) }}</dd></div>@endforeach</dl>
        </section>
    </div>

    <div class="grid shrink-0 border-t border-line xl:grid-cols-3">
        <section class="min-w-0 xl:border-e xl:border-line" aria-label="Needs attention">
            <div class="flex items-center justify-between gap-3 px-5 pt-5 pb-2 md:px-8"><div><h2 class="{{ $h }}">Needs attention</h2><p class="mt-1 text-[12.5px] text-ink-3">A person has to look at these</p></div><a href="{{ route('leads.list', ['status' => 'attention']) }}" class="-my-2.5 py-2.5 text-[13px] font-medium text-accent hover:underline">View all</a></div>
            <ul role="list">
                @forelse ($attention as $lead)
                    <li class="border-t border-line"><a href="{{ route('leads.show', $lead) }}" class="flex items-center justify-between gap-3 px-5 py-3 transition hover:bg-surface-2 md:px-8"><span class="min-w-0"><span class="block truncate text-[14px] font-medium">{{ $lead->fullName() }}</span><span class="block truncate text-[12.5px] text-ink-3">{{ $lead->status === 'held' ? 'No consent to contact' : (\Illuminate\Support\Str::limit(\App\Support\HumanEvent::crmError($lead->last_error), 70) ?: 'Unassigned available') }}</span></span><x-ui.status :status="$lead->status"/></a></li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">Nothing needs attention.</li>
                @endforelse
            </ul>
        </section>
        <section class="min-w-0 border-t border-line px-5 py-5 md:px-8 xl:border-e xl:border-t-0 xl:px-6" aria-label="Sources">
            <h2 class="{{ $h }}">Sources</h2><p class="mt-1 text-[12.5px] text-ink-3">Leads in the last 14 days</p>
            @php($smax = max(1, collect($sources)->max('count')))
            <ul class="mt-4 grid gap-3" role="list">
                @forelse ($sources as $s)
                    <li><div class="flex items-baseline justify-between gap-3 text-[13.5px]"><span class="min-w-0 truncate font-medium">{{ $s['name'] }}</span><span class="shrink-0"><b class="clock">{{ number_format($s['count']) }}</b> <span class="text-ink-3">· {{ $s['hot'] }} hot</span></span></div><div class="mt-1 h-1.5 overflow-hidden rounded-full bg-surface-3"><div class="h-full rounded-full bg-accent" style="width: {{ $s['count'] / $smax * 100 }}%"></div></div></li>
                @empty
                    <li class="text-[13.5px] text-ink-3">No sources yet.</li>
                @endforelse
            </ul>
        </section>
        <section class="min-w-0 border-t border-line px-5 py-5 md:px-8 xl:border-t-0 xl:px-6" aria-label="CRM sync attempts">
            <h2 class="{{ $h }}">CRM sync attempts</h2><p class="mt-1 text-[12.5px] text-ink-3">Last 24 hours</p>
            <dl class="mt-4 grid gap-2 text-[13.5px]">
                <div class="flex justify-between"><dt>Succeeded</dt><dd class="clock font-semibold text-ok">{{ number_format($attempts['success']) }}</dd></div>
                <div class="flex justify-between"><dt>Failed, will retry</dt><dd class="clock font-semibold text-warn">{{ number_format($attempts['retry']) }}</dd></div>
                <div class="flex justify-between"><dt>Rejected</dt><dd class="clock font-semibold {{ $attempts['failed'] > 0 ? 'text-late' : '' }}">{{ number_format($attempts['failed']) }}</dd></div>
            </dl>
            <div class="mt-4 border-t border-line pt-3 text-[12.5px]">
                <div class="flex items-center justify-between gap-2"><span class="font-medium">Automatic retries</span>
                    @if ($age === null)<span class="rounded-full bg-warn-soft px-2 py-0.5 text-[12px] font-medium text-warn">never ran</span>@elseif (\App\Services\SchedulerHealth::isStale())<span class="rounded-full bg-warn-soft px-2 py-0.5 text-[12px] font-medium text-warn">idle {{ (int) round($age / 60) }} min</span>@else<span class="rounded-full bg-ok-soft px-2 py-0.5 text-[12px] font-medium text-ok">ran {{ $age }} s ago</span>@endif</div>
                <p class="mt-2 text-ink-3">A lead that could not be saved to the CRM is tried again after 30 seconds, 2 minutes, 10 minutes and 30 minutes. After five tries it moves to Needs attention. Retries also run whenever someone uses the app or a new lead arrives.</p>
            </div>
        </section>
    </div>
</div>
@endsection
