@extends('layouts.shell')
@section('title', __('Call report'))

@php
    $dur = fn (?int $s) => $s === null ? '–' : ($s >= 3600 ? intdiv($s, 3600).' h '.intdiv($s % 3600, 60).' min' : ($s >= 60 ? intdiv($s, 60).' min '.($s % 60).' s' : $s.' s'));
    $th = 'px-3 py-2.5 text-end text-[12px] font-medium uppercase tracking-wide text-ink-3';
    $td = 'clock px-3 py-3 text-end';
    $pill = fn (string $c) => 'rounded-full px-2 py-0.5 text-[12px] font-medium '.$c;
    $periods = [7 => 'Last 7 days', 14 => 'Last 14 days', 30 => 'Last 30 days', 90 => 'Last 90 days'];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="flex shrink-0 flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Call report') }}</h1>
            <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Calls the phone system reported, per lead owner. "Answered" is the phone system\'s word, not proof of a conversation.') }}</p>
        </div>
        <x-ui.period :options="$periods" :value="$days"/>
    </header>

    <div class="grid shrink-0 gap-3 border-t border-line px-5 py-5 sm:grid-cols-2 lg:grid-cols-4 md:px-8">
        <x-ui.stat label="{{ __('Calls') }}" note="{{ __('Finished calls on a lead') }}">{{ number_format($totals['calls']) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Talk time') }}" note="{{ __('Answered calls only') }}">{{ $dur($totals['talk_seconds']) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Missed incoming') }}" note="{{ __('In this period') }}">{{ number_format($totals['missed']) }}</x-ui.stat>
        <x-ui.stat label="{{ __('Missed, not called back') }}" note="{{ __('No outgoing call since') }}" :alert="$totals['waiting'] > 0">{{ number_format($totals['waiting']) }}</x-ui.stat>
    </div>

    <div class="shrink-0 overflow-x-auto border-t border-line">
        <table class="w-full min-w-[1040px] text-[13.5px]">
            <thead><tr class="border-b border-line bg-surface-2">
                <th class="px-3 py-2.5 ps-5 text-start text-[12px] font-medium uppercase tracking-wide text-ink-3 md:ps-8">{{ __('Owner') }}</th>
                <th class="{{ $th }}">{{ __('Calls') }}</th>
                <th class="{{ $th }}" title="{{ __('Incoming / outgoing') }}">{{ __('In / out') }}</th>
                <th class="{{ $th }}">{{ __('Answered') }}</th>
                <th class="{{ $th }}">{{ __('Missed in') }}</th>
                <th class="{{ $th }}" title="{{ __('Share of incoming calls that were answered') }}">{{ __('Incoming answered') }}</th>
                <th class="{{ $th }}">{{ __('Talk time') }}</th>
                <th class="{{ $th }}" title="{{ __('Average length of an answered call') }}">{{ __('Avg talk') }}</th>
                <th class="{{ $th }}" title="{{ __('Middle time from a missed call to the next outgoing call to the same lead') }}">{{ __('Median callback') }}</th>
                <th class="{{ $th }}" title="{{ __('Missed calls with no callback yet') }}">{{ __('Waiting') }}</th>
                <th class="{{ $th }}" title="{{ __('Calls that were scored') }}">{{ __('Scored') }}</th>
                <th class="{{ $th }} pe-5 md:pe-8" title="{{ __('Average call score, 0 to 100 percent') }}">{{ __('Avg score') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($rows as $r)
                <tr class="border-b border-line">
                    <td class="px-3 py-3 ps-5 font-medium md:ps-8">{{ $r['owner'] }}</td>
                    <td class="{{ $td }}">{{ number_format($r['calls']) }}</td>
                    <td class="{{ $td }}">{{ $r['inbound'] }} / {{ $r['outbound'] }}</td>
                    <td class="{{ $td }}">{{ number_format($r['answered']) }}</td>
                    <td class="{{ $td }}">{{ number_format($r['missed']) }}</td>
                    <td class="{{ $td }}">@if ($r['answer_rate'] === null)<span class="text-ink-3">{{ __('No calls') }}</span>@else<span class="{{ $pill($r['answer_rate'] >= 80 ? 'bg-ok-soft text-ok' : ($r['answer_rate'] >= 50 ? 'bg-warn-soft text-warn' : 'bg-late-soft text-late')) }}">{{ $r['answer_rate'] }}%</span>@endif</td>
                    <td class="{{ $td }}">{{ $dur($r['talk_seconds']) }}</td>
                    <td class="{{ $td }}">{{ $dur($r['avg_talk']) }}</td>
                    <td class="{{ $td }}">{{ $dur($r['median_callback']) }}</td>
                    <td class="{{ $td }}">{{ number_format($r['waiting']) }}</td>
                    <td class="{{ $td }}">{{ number_format($r['scored']) }}</td>
                    <td class="{{ $td }} pe-5 md:pe-8">@if ($r['avg_score'] === null)<span class="text-ink-3">{{ __('Not scored') }}</span>@else<span class="{{ $pill($r['avg_score'] >= 75 ? 'bg-ok-soft text-ok' : ($r['avg_score'] >= 50 ? 'bg-warn-soft text-warn' : 'bg-late-soft text-late')) }}">{{ $r['avg_score'] }}%</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="12" class="px-6 py-16 text-center text-[14px] text-ink-3">{{ __('No calls in this period.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="max-w-4xl shrink-0 px-5 py-5 text-[12.5px] leading-5 text-ink-3 md:px-8">{{ __('Calls are grouped by the owner of the lead they belong to. Median callback is the time from a missed incoming call to the next outgoing call to the same lead. Calls that were never matched to a lead are not in this report.') }}</p>
</div>
@endsection
