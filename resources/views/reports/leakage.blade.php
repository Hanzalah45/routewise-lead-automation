@extends('layouts.shell')
@section('title', __('Monday report'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $periods = [7 => 'Last 7 days', 14 => 'Last 14 days', 30 => 'Last 30 days'];
    $s = $r['states'];
    $t = $r['total'];
    $human = fn ($sec) => \App\Services\Engage\SlaMetrics::human($sec);
    $wait = fn ($lead) => \App\Services\Engage\SlaMetrics::human((int) abs($lead->received_at->diffInSeconds(now())));
    $parts = [
        ['in_time', 'Answered in time', 'bg-ok', 'A person made first contact before the deadline.'],
        ['late', 'Answered late', 'bg-warn', 'A person made first contact after the deadline.'],
        ['waiting_late', 'Waiting, past the deadline', 'bg-late', 'Nobody has made first contact and the deadline has passed.'],
        ['waiting_ok', 'Waiting, still in time', 'bg-accent', 'Nobody has made first contact yet; the deadline has not passed.'],
        ['closed_unanswered', 'Closed without a reply', 'bg-surface-3', 'Someone closed the lead before anyone made first contact. The reason is on the lead.'],
        ['untracked', 'No deadline running', 'bg-ink-3', 'For example a lead typed in by hand.'],
    ];
    $money = fn ($cents, $cur) => \App\Support\Money::format($cents, $cur);
    $n = fn ($v, $class = '') => '<b class="font-semibold '.$class.'">'.number_format($v).'</b>';
    $sentence = $n($t).($t === 1 ? ' enquiry' : ' enquiries').' came in. '
        .$n($s['in_time'], 'text-ok').($s['in_time'] === 1 ? ' was' : ' were').' answered in time'
        .($s['late'] > 0 ? ', '.$n($s['late'], 'text-warn').' late' : '')
        .($s['waiting_late'] > 0 ? ', and '.$n($s['waiting_late'], 'text-late').($s['waiting_late'] === 1 ? ' is' : ' are').' still waiting past the deadline.' : '. Nobody is waiting past a deadline.');
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="flex shrink-0 flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Monday report') }}</h1>
            <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Where enquiries went missing, who is waiting, and what to open first.') }}</p>
        </div>
        <x-ui.period :options="$periods" :value="$r['days']"/>
    </header>

    @if ($t === 0)
        <div class="border-t border-line px-6 py-16 text-center">
            <p class="text-[15px] font-medium">No enquiries came in during these {{ $r['days'] }} days.</p>
            <p class="mt-1 text-[13px] text-ink-3">{{ __('When they do, you will see here how fast each one was answered. Check') }} <a href="{{ route('sources.index') }}" class="font-medium text-accent underline">{{ __('your lead sources') }}</a> {{ __('if you expected some.') }}</p>
        </div>
    @else
        <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Summary') }}">
            <p class="max-w-3xl text-[18px] leading-[28px] md:text-[20px]">
                {!! $sentence !!}
            </p>

            <div class="mt-5 flex h-3 max-w-3xl overflow-hidden rounded-full bg-surface-3" role="img" aria-label="{{ collect($parts)->map(fn ($p) => $p[1].': '.$s[$p[0]])->implode(', ') }}">
                @foreach ($parts as [$key, $label, $color])
                    @if ($s[$key] > 0)<span class="{{ $color }} h-full" style="width: {{ round($s[$key] * 100 / $t, 2) }}%" title="{{ $label }}: {{ $s[$key] }}"></span>@endif
                @endforeach
            </div>
            <ul class="mt-4 grid max-w-3xl gap-x-6 gap-y-2 text-[13px] sm:grid-cols-2" role="list">
                @foreach ($parts as [$key, $label, $color, $help])
                    @if ($s[$key] > 0 || in_array($key, ['in_time', 'late', 'waiting_late'], true))
                        <li class="flex items-baseline gap-2"><span class="{{ $color }} size-2.5 shrink-0 translate-y-px rounded-full" aria-hidden="true"></span><span class="text-ink-2" title="{{ $help }}">{{ $label }}</span><span class="clock ms-auto font-medium">{{ number_format($s[$key]) }}</span></li>
                    @endif
                @endforeach
            </ul>
        </section>

        <div class="grid shrink-0 gap-3 border-t border-line px-5 py-5 sm:grid-cols-2 xl:grid-cols-4 md:px-8">
            <x-ui.stat label="{{ __('Typical wait for a first contact') }}" :note="$r['median_seconds'] === null ? 'No first contact recorded yet' : 'The middle value, from arrival to a person\'s first contact'">{{ $human($r['median_seconds']) }}</x-ui.stat>
            <x-ui.stat label="{{ __('Waiting past the deadline, right now') }}" :alert="$r['overdue_now'] > 0" note="{{ __('All time, not only this period') }}">{{ number_format($r['overdue_now']) }}</x-ui.stat>
            <x-ui.stat label="{{ __('Handed on, then answered') }}" :note="'Of '.number_format($r['escalated']).' escalated to someone else'">{{ number_format($r['recovered']) }}</x-ui.stat>
            <x-ui.stat label="{{ __('Contacted, then nothing') }}" :alert="$r['no_next_step_total'] > 0" :note="'No next step for '.\App\Services\Engage\LeakageReport::NO_NEXT_STEP_DAYS.' days or more'">{{ number_format($r['no_next_step_total']) }}</x-ui.stat>
        </div>

        <section class="border-t border-line" aria-label="{{ __('Waiting past the deadline') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">Open these first · {{ number_format($r['overdue_now']) }} waiting past the deadline</h2>
            @forelse ($r['needs_attention'] as $lead)
                <a href="{{ route('leads.focus', $lead) }}" class="flex flex-wrap items-baseline gap-x-4 gap-y-0.5 border-t border-line px-5 py-3 transition hover:bg-surface-2 md:px-8">
                    <span class="min-w-0 flex-1 basis-40 truncate text-[14px] font-medium">{{ $lead->fullName() }}</span>
                    <span class="text-[13px] text-ink-3">{{ $lead->owner?->name ?? 'Unassigned' }} · {{ $lead->source?->name ?? 'Direct' }}</span>
                    <span class="clock text-[13px] font-medium text-late">waiting {{ $wait($lead) }}</span>
                </a>
            @empty
                <p class="border-t border-line px-5 py-4 text-[13.5px] text-ink-2 md:px-8">{{ __('Nobody is waiting past a deadline.') }} </p>
            @endforelse
            @if ($r['overdue_now'] > count($r['needs_attention']))<p class="border-t border-line px-5 py-3 text-[13px] text-ink-3 md:px-8">Showing the {{ count($r['needs_attention']) }} who waited longest. <a href="{{ route('today') }}" class="font-medium text-accent underline">{{ __('Open Today') }}</a> for everyone.</p>@endif
        </section>

        <section class="border-t border-line" aria-label="{{ __('Contacted, then nothing') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">Contacted, then nothing · {{ number_format($r['no_next_step_total']) }}</h2>
            <p class="px-5 pb-2 text-[13px] text-ink-3 md:px-8">Someone made first contact, but there is no follow-up planned, no meeting booked and nothing recorded for {{ \App\Services\Engage\LeakageReport::NO_NEXT_STEP_DAYS }} days or more. Leads whose deal is already won or lost are left out.</p>
            @forelse ($r['no_next_step'] as $lead)
                <a href="{{ route('leads.focus', $lead) }}" class="flex flex-wrap items-baseline gap-x-4 gap-y-0.5 border-t border-line px-5 py-3 transition hover:bg-surface-2 md:px-8">
                    <span class="min-w-0 flex-1 basis-40 truncate text-[14px] font-medium">{{ $lead->fullName() }}</span>
                    <span class="text-[13px] text-ink-3">{{ $lead->owner?->name ?? 'Unassigned' }}</span>
                    <span class="clock text-[13px] text-ink-2">contacted {{ $lead->first_response_at->diffForHumans() }}</span>
                </a>
            @empty
                <p class="border-t border-line px-5 py-4 text-[13.5px] text-ink-2 md:px-8">{{ __('Every contacted lead has a next step.') }}</p>
            @endforelse
        </section>

        <section class="border-t border-line" aria-label="{{ __('By person') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">{{ __('By person') }}</h2>
            <ul role="list">
                @foreach ($r['owners'] as $o)
                    <li class="flex flex-wrap items-baseline gap-x-5 gap-y-1 border-t border-line px-5 py-3 md:px-8">
                        <span class="min-w-0 flex-1 basis-40 truncate text-[14px] font-medium">{{ $o['name'] }}</span>
                        <span class="text-[13px] text-ink-2"><span class="clock font-medium">{{ number_format($o['total']) }}</span> {{ $o['total'] === 1 ? 'lead' : 'leads' }}</span>
                        <span class="text-[13px] text-ink-2"><span class="clock font-medium text-ok">{{ $o['in_time'] }}</span> in time @if ($o['in_time_pct'] !== null)({{ $o['in_time_pct'] }}% of those answered)@endif</span>
                        @if ($o['late'] > 0)<span class="text-[13px] text-ink-2"><span class="clock font-medium text-warn">{{ $o['late'] }}</span> late</span>@endif
                        @if ($o['waiting_late'] > 0)<span class="text-[13px] text-ink-2"><span class="clock font-medium text-late">{{ $o['waiting_late'] }}</span> waiting past deadline</span>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @php $d = $r['stale_deals']; @endphp
    <section class="border-t border-line px-5 py-5 md:px-8" aria-label="{{ __('Deals nobody has touched') }}">
        <h2 class="{{ $h }}">Open deals nobody has touched for {{ \App\Services\Engage\LeakageReport::STALE_DEAL_DAYS }} days</h2>
        @if ($d['count'] === 0)
            <p class="mt-2 text-[13.5px] text-ink-2">{{ __('Every open deal has had recent activity.') }}</p>
        @else
            <p class="mt-2 text-[15px]"><b class="font-semibold">{{ number_format($d['count']) }}</b> {{ $d['count'] === 1 ? 'deal' : 'deals' }}@if ($d['by_currency']) with an estimated value of @foreach ($d['by_currency'] as $cur => $cents)<b class="font-semibold">{{ $money($cents, $cur) }}</b>@if (! $loop->last) and @endif @endforeach @endif.@if ($d['without_value'] > 0) {{ $d['without_value'] }} {{ $d['without_value'] === 1 ? 'has' : 'have' }} no value entered.@endif</p>
            <p class="mt-1 max-w-2xl text-[12.5px] text-ink-3">{{ __('This is the value written on the deals, per currency and never converted. It is not lost revenue: some of these may still be won.') }}</p>
            <ul class="mt-3 max-w-2xl divide-y divide-line text-[13.5px]" role="list">
                @foreach ($d['deals'] as $deal)
                    <li><a href="{{ route('deals.show', $deal) }}" class="flex flex-wrap items-baseline gap-x-4 gap-y-0.5 py-2.5 transition hover:text-accent"><span class="min-w-0 flex-1 basis-40 truncate font-medium">{{ $deal->name }}</span><span class="clock text-ink-2">{{ $deal->amount_cents !== null ? $money($deal->amount_cents, $deal->currency) : 'No value' }}</span></a></li>
                @endforeach
            </ul>
        @endif
    </section>

    <p class="shrink-0 border-t border-line px-5 py-5 text-[12.5px] text-ink-3 md:px-8">{{ __('First contact counts only when a person records it (a call, a message or an email they sent). The automatic first reply does not count. Only leads you are allowed to see are included. Spam, duplicates and leads without consent are left out.') }}</p>
</div>
@endsection
