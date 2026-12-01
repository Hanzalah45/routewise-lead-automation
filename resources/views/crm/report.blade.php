@extends('layouts.shell')
@section('title', __('Pipeline report'))

@php
    $r = $report;
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $th = 'px-3 py-2.5 text-end text-[12px] font-medium uppercase tracking-wide text-ink-3';
    $thl = 'px-3 py-2.5 text-start text-[12px] font-medium uppercase tracking-wide text-ink-3';
    $td = 'clock px-3 py-3 text-end align-top';
    $tdl = 'px-3 py-3 align-top';
    $none = fn (int $cols, string $msg) => '<tr><td colspan="'.$cols.'" class="px-6 py-10 text-center text-[13.5px] text-ink-3">'.e($msg).'</td></tr>';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="flex shrink-0 flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Pipeline report') }}</h1>
            <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('What is in the pipeline, what has closed, and where deals are stuck. Amounts are added up per currency and never converted.') }}</p>
        </div>
        <x-ui.period :options="$periods" :value="$r['days']"/>
        @if ($r['capped'])<p class="mt-3 rounded-xl border border-warn/40 bg-warn/10 px-4 py-3 text-[13.5px] text-ink-2" role="status">This workspace has more deals than one report can read ({{ number_format($r['capped']['open']) }} open, {{ number_format($r['capped']['closed']) }} closed in this period). The figures below use the newest {{ number_format($r['capped']['limit']) }} of each, so they are lower than the real totals. Use a shorter period to see everything.</p>@endif
    </header>

    <div class="grid shrink-0 gap-3 border-t border-line px-5 py-5 sm:grid-cols-2 xl:grid-cols-4 md:px-8">
        <x-ui.stat label="{{ __('Open deals') }}"><span>{{ number_format($r['open']['count']) }}</span><x-slot:note>@include('crm.partials.money-split', ['value' => $r['open']['value']])</x-slot:note></x-ui.stat>
        <x-ui.stat label="{{ __('Weighted value of open deals') }}" note="{{ __('Not a prediction. See the notes below.') }}"><span class="text-[20px]">@include('crm.partials.money-list', ['totals' => $r['open']['weighted']])</span></x-ui.stat>
        <x-ui.stat label="Win rate, {{ strtolower($periods[$r['days']] ?? '') }}" :note="$r['results']['won'].' won, '.$r['results']['lost'].' lost'">{{ $r['results']['winRate'] === null ? 'None closed in this period' : $r['results']['winRate'].'%' }}</x-ui.stat>
        <x-ui.stat label="{{ __('Won revenue') }}" :note="$r['results']['avgDaysToWin'] === null ? 'No deals won in this period' : 'About '.$r['results']['avgDaysToWin'].' days from created to won'"><span class="text-[20px]">@include('crm.partials.money-split', ['value' => $r['results']['wonValue']])</span></x-ui.stat>
    </div>

    <div class="grid shrink-0 border-t border-line xl:grid-cols-2">
        <section class="min-w-0 xl:border-e xl:border-line" aria-label="{{ __('Open pipeline by stage') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">{{ __('Open pipeline by stage') }}</h2>
            <div class="overflow-x-auto"><table class="w-full min-w-[420px] text-[13.5px]">
                <thead><tr class="border-y border-line bg-surface-2"><th class="{{ $thl }} ps-5 md:ps-8">{{ __('Stage') }}</th><th class="{{ $th }}">{{ __('Deals') }}</th><th class="{{ $th }}" title="{{ __('Chance a deal in this stage is won, set in Pipeline stages') }}">{{ __('Probability') }}</th><th class="{{ $th }} pe-5 md:pe-8">{{ __('Value') }}</th></tr></thead>
                <tbody>@forelse ($r['open']['stages'] as $s)<tr class="border-b border-line"><td class="{{ $tdl }} ps-5 md:ps-8">{{ $s['name'] }}</td><td class="{{ $td }}">{{ number_format($s['count']) }}</td><td class="{{ $td }}">{{ $s['probability'] }}%</td><td class="px-3 py-3 pe-5 text-end align-top md:pe-8">@include('crm.partials.money-split', ['value' => $s['value']])</td></tr>
                @empty{!! $none(4, 'No open deals.') !!}@endforelse</tbody>
            </table></div>
        </section>
        <section class="min-w-0 border-t border-line xl:border-t-0" aria-label="{{ __('Forecast by expected close date') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">{{ __('Forecast by expected close date') }} <span class="normal-case tracking-normal">{{ __('(open deals only)') }}</span></h2>
            <div class="overflow-x-auto"><table class="w-full min-w-[460px] text-[13.5px]">
                <thead><tr class="border-y border-line bg-surface-2"><th class="{{ $thl }} ps-5 md:ps-8">{{ __('When') }}</th><th class="{{ $th }}">{{ __('Deals') }}</th><th class="{{ $th }}">{{ __('Value') }}</th><th class="{{ $th }} pe-5 md:pe-8" title="{{ __('Amount times the stage\'s win probability') }}">{{ __('Weighted') }}</th></tr></thead>
                <tbody>@forelse ($r['forecast'] as $f)<tr class="border-b border-line"><td class="{{ $tdl }} ps-5 md:ps-8">{{ $f['label'] }}</td><td class="{{ $td }}">{{ number_format($f['count']) }}</td><td class="px-3 py-3 text-end align-top">@include('crm.partials.money-split', ['value' => $f['value']])</td><td class="px-3 py-3 pe-5 text-end align-top md:pe-8">@include('crm.partials.money-list', ['totals' => $f['weighted']])</td></tr>
                @empty{!! $none(4, 'No open deals.') !!}@endforelse</tbody>
            </table></div>
        </section>
    </div>

    <section class="shrink-0 border-t border-line" aria-label="{{ __('Which sources become won deals') }}">
        <h2 class="{{ $h }} px-5 pt-5 pb-1 md:px-8">{{ __('Which sources become won deals') }}</h2>
        <p class="px-5 pb-2 text-[12.5px] text-ink-3 md:px-8">{{ __('By the source recorded on the deal\'s contact.') }}</p>
        <div class="overflow-x-auto"><table class="w-full min-w-[640px] text-[13.5px]">
            <thead><tr class="border-y border-line bg-surface-2"><th class="{{ $thl }} ps-5 md:ps-8">{{ __('Source') }}</th><th class="{{ $th }}">{{ __('Deals created') }}</th><th class="{{ $th }}">{{ __('Won') }}</th><th class="{{ $th }}">{{ __('Lost') }}</th><th class="{{ $th }}">{{ __('Win rate') }}</th><th class="{{ $th }} pe-5 md:pe-8">{{ __('Won value') }}</th></tr></thead>
            <tbody>@forelse ($r['bySource'] as $s)<tr class="border-b border-line"><td class="{{ $tdl }} ps-5 md:ps-8">{{ $s['source'] === 'unknown' ? 'No source' : $s['source'] }}</td><td class="{{ $td }}">{{ number_format($s['created']) }}</td><td class="{{ $td }}">{{ number_format($s['won']) }}</td><td class="{{ $td }}">{{ number_format($s['lost']) }}</td><td class="{{ $td }}">{{ $s['winRate'] === null ? 'None closed in this period' : $s['winRate'].'%' }}</td><td class="px-3 py-3 pe-5 text-end align-top md:pe-8">@include('crm.partials.money-split', ['value' => $s['wonValue']])</td></tr>
            @empty{!! $none(6, 'No deals in this period.') !!}@endforelse</tbody>
        </table></div>
    </section>

    <div class="grid shrink-0 border-t border-line xl:grid-cols-2">
        <section class="min-w-0 xl:border-e xl:border-line" aria-label="{{ __('By owner') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">{{ __('By owner') }}</h2>
            <div class="overflow-x-auto"><table class="w-full min-w-[520px] text-[13.5px]">
                <thead><tr class="border-y border-line bg-surface-2"><th class="{{ $thl }} ps-5 md:ps-8">{{ __('Owner') }}</th><th class="{{ $th }}">{{ __('Open') }}</th><th class="{{ $th }}">{{ __('Open value') }}</th><th class="{{ $th }}">{{ __('Won') }}</th><th class="{{ $th }} pe-5 md:pe-8">{{ __('Won value') }}</th></tr></thead>
                <tbody>@forelse ($r['byOwner'] as $o)<tr class="border-b border-line"><td class="{{ $tdl }} ps-5 md:ps-8">{{ $o['owner'] }}</td><td class="{{ $td }}">{{ number_format($o['open']) }}</td><td class="px-3 py-3 text-end align-top">@include('crm.partials.money-split', ['value' => $o['openValue']])</td><td class="{{ $td }}">{{ number_format($o['won']) }}</td><td class="px-3 py-3 pe-5 text-end align-top md:pe-8">@include('crm.partials.money-split', ['value' => $o['wonValue']])</td></tr>
                @empty{!! $none(5, 'No deals yet.') !!}@endforelse</tbody>
            </table></div>
        </section>
        <section class="min-w-0 border-t border-line xl:border-t-0" aria-label="{{ __('Stalled deals') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-1 md:px-8">{{ __('Stalled deals') }}</h2>
            <p class="px-5 pb-2 text-[12.5px] text-ink-3 md:px-8">Open and untouched for {{ $stalledDays }} days or more.</p>
            <ul role="list">
                @forelse ($r['stalled'] as $d)
                    <li class="border-t border-line"><a href="{{ route('deals.show', $d) }}" class="flex items-center justify-between gap-4 px-5 py-3 transition hover:bg-surface-2 md:px-8"><span class="min-w-0"><span class="block truncate text-[14px] font-medium">{{ $d->name }}</span><span class="block truncate text-[12.5px] text-ink-3">{{ $d->stage->name }} · {{ $d->owner?->name ?? 'Unassigned' }}</span></span><span class="shrink-0 text-[12.5px] text-ink-3">Last touched {{ $d->last_touch->diffForHumans() }}</span></a></li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('Nothing is stuck.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>

    <div class="max-w-4xl shrink-0 space-y-3 border-t border-line px-5 py-5 text-[12.5px] leading-5 text-ink-3 md:px-8">
        <p><b class="text-ink-2">{{ __('Confirmed') }}</b> {{ __('means a person marked the amount as confirmed.') }} <b class="text-ink-2">{{ __('Estimated') }}</b> {{ __('is any other amount, including amounts saved before this was tracked.') }} <b class="text-ink-2">{{ __('Not set') }}</b> {{ __('means nobody entered an amount: those deals are counted but never added up, and never read as zero. Totals are per currency and nothing is converted.') }}</p>
        <p><b class="text-ink-2">{{ __('Weighted') }}</b> {{ __('is each open deal\'s amount times its stage\'s win probability (set in Pipeline stages), added up exactly and rounded once to the cent. Those probabilities are your own estimates, so it shows the shape of the pipeline, not what will close.') }} <b class="text-ink-2">{{ __('Won revenue') }}</b> {{ __('is separate: it adds up only deals that were actually moved to a won stage in the period. With only a few deals these figures are not statistically meaningful.') }}</p>
    </div>
</div>
@endsection
