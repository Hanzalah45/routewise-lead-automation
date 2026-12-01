@extends('layouts.shell')
@section('title', __('Source report'))

@php
    $th = 'px-3 py-2.5 text-end text-[12px] font-medium uppercase tracking-wide text-ink-3';
    $td = 'clock px-3 py-3 text-end';
    $pill = fn (string $good) => 'rounded-full px-2 py-0.5 text-[12px] font-medium '.$good;
    $periods = [7 => 'Last 7 days', 14 => 'Last 14 days', 30 => 'Last 30 days', 90 => 'Last 90 days'];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="flex shrink-0 flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Source report') }}</h1>
            <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Which source brings leads worth chasing, and how fast each one gets answered.') }}</p>
        </div>
        <x-ui.period :options="$periods" :value="$days"/>
    </header>

    <div class="shrink-0 overflow-x-auto border-t border-line">
        <table class="w-full min-w-[1180px] text-[13.5px]">
            <thead><tr class="border-b border-line bg-surface-2">
                <th class="px-3 py-2.5 ps-5 text-start text-[12px] font-medium uppercase tracking-wide text-ink-3 md:ps-8">{{ __('Source') }}</th>
                <th class="{{ $th }}" title="{{ __('Leads that arrived in this period') }}">{{ __('Received') }}</th>
                <th class="{{ $th }}" title="{{ __('Excludes spam, duplicates and leads without consent') }}">{{ __('Qualified') }}</th>
                <th class="{{ $th }}">{{ __('Hot') }}</th>
                <th class="{{ $th }}" title="{{ __('Read from the message') }}">{{ __('Buying intent') }}</th>
                <th class="{{ $th }}" title="{{ __('Leads that showed clear buying intent and urgency, so they got the shortest reply deadline') }}">{{ __('Fast track') }}</th>
                <th class="{{ $th }}">{{ __('Saved in CRM') }}</th>
                <th class="{{ $th }}" title="{{ __('Share of received leads that were spam or duplicates') }}">{{ __('Spam or duplicate') }}</th>
                <th class="{{ $th }}" title="{{ __('Average score, 0 to 100') }}">{{ __('Avg score') }}</th>
                <th class="{{ $th }}" title="{{ __('Deals won in this period, from contacts that came through this source') }}">{{ __('Deals won') }}</th>
                <th class="{{ $th }}" title="{{ __('Won deals as a share of deals won or lost in this period') }}">{{ __('Win rate') }}</th>
                <th class="{{ $th }}" title="{{ __('Middle time from routing to first contact') }}">{{ __('Median first contact') }}</th>
                <th class="{{ $th }} pe-5 md:pe-8" title="{{ __('Share of finished clocks that were answered in time') }}">{{ __('Within deadline') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr class="border-b border-line">
                    <td class="px-3 py-3 ps-5 font-medium md:ps-8">{{ $r['name'] }}</td>
                    <td class="{{ $td }}">{{ number_format($r['received']) }}</td>
                    <td class="{{ $td }}">{{ number_format($r['qualified']) }}</td>
                    <td class="{{ $td }}"><b>{{ number_format($r['hot']) }}</b>@if ($r['qualified'] > 0)<span class="block text-[12px] font-normal text-ink-3">{{ (int) round($r['hot'] / $r['qualified'] * 100) }}% of qualified</span>@endif</td>
                    <td class="{{ $td }}">{{ number_format($r['buying']) }}</td>
                    <td class="{{ $td }}">{{ number_format($r['fast']) }}</td>
                    <td class="{{ $td }}">{{ number_format($r['synced']) }}</td>
                    <td class="{{ $td }}">@if ($r['junk_pct'] === null)<span class="text-ink-3">{{ __('No leads') }}</span>@else<span class="{{ $pill($r['junk_pct'] >= 30 ? 'bg-late-soft text-late' : 'bg-surface-3 text-ink-2') }}">{{ $r['junk_pct'] }}%</span>@endif</td>
                    <td class="{{ $td }}">{{ $r['avg_score'] ?? '–' }}</td>
                    <td class="{{ $td }}">{{ number_format($r['won']) }}@if ($r['lost'] > 0)<span class="block text-[12px] font-normal text-ink-3">{{ number_format($r['lost']) }} lost</span>@endif</td>
                    <td class="{{ $td }}">@if ($r['win_rate'] === null)<span class="text-ink-3">{{ __('No deals decided') }}</span>@else<span class="{{ $pill($r['win_rate'] >= 50 ? 'bg-ok-soft text-ok' : 'bg-surface-3 text-ink-2') }}">{{ $r['win_rate'] }}%</span>@endif</td>
                    <td class="{{ $td }}">{{ \App\Services\Engage\SlaMetrics::human($r['median']) }}</td>
                    <td class="{{ $td }} pe-5 md:pe-8">@if ($r['met_pct'] === null)<span class="text-ink-3">{{ __('No lead contacted yet') }}</span>@else<span class="{{ $pill($r['met_pct'] >= 80 ? 'bg-ok-soft text-ok' : ($r['met_pct'] >= 50 ? 'bg-warn-soft text-warn' : 'bg-late-soft text-late')) }}">{{ $r['met_pct'] }}%</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="13" class="px-6 py-16 text-center text-[14px] text-ink-3">{{ __('No sources yet.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p class="max-w-4xl shrink-0 px-5 py-5 text-[12.5px] leading-5 text-ink-3 md:px-8">{{ number_format($total) }} {{ $total === 1 ? 'lead' : 'leads' }} in this period. <b class="text-ink-2">{{ __('Qualified') }}</b> {{ __('excludes spam, duplicates and leads without consent.') }} <b class="text-ink-2">{{ __('Buying intent') }}</b> {{ __('comes from the message reader (rule-based unless an AI provider is set up).') }} <b class="text-ink-2">{{ __('Within deadline') }}</b> {{ __('counts leads whose clock has finished or been missed. Won and lost deals are not tracked here, so this shows lead quality, not revenue.') }}</p>
</div>
@endsection
