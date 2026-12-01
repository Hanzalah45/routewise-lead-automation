@extends('layouts.shell')
@section('title', __('Pipeline'))

@php
    $hue = fn ($name) => crc32((string) $name) % 6;
    $money = fn (array $totals) => collect($totals)->map(fn ($cents, $cur) => \App\Support\Money::format($cents, $cur))->implode(' · ');
    $dot = ['open' => 'bg-accent', 'won' => 'bg-ok', 'lost' => 'bg-ink-3'];
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-5 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Pipeline') }}</h1>
            <p class="mt-1 text-[14px] text-ink-2">
                {{ $pipeline->name }}.
                @if ($openTotals) {{ $money($openTotals) }} still open. @else Nothing valued yet. @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <form method="get" x-data="autoSubmit">
                @if ($pipelines->count() > 1)<x-ui.pick name="pipeline" label="{{ __('Pipeline') }}" :value="$pipeline->id" :options="$pipelines->pluck('name', 'id')->all()"/>@endif
                <x-ui.pick name="owner" label="{{ __('Owner') }}" :value="request('owner')" :options="collect(['' => 'Everyone\'s deals', 'none' => 'Unassigned'])->union($owners->pluck('name', 'id')->all())->all()"/>
            </form>
            @if ($canAct)
                <a href="{{ route('deals.create', $pipeline->is_default ? [] : ['pipeline' => $pipeline->id]) }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">
                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>New deal
                </a>
            @endif
        </div>
    </header>

    <div x-data="dealBoard" @dragstart="start" @dragend="end" @dragover="over" @dragleave="leave" @drop="drop" class="flex min-h-0 flex-1 snap-x snap-mandatory scroll-px-5 gap-4 overflow-x-auto md:snap-none border-t border-line px-5 py-5 md:px-8" role="list">
        @foreach ($columns as $col)
            @php($stage = $col['stage'])
            <section role="listitem" aria-label="{{ $stage->name }}" class="flex min-h-0 w-[86vw] shrink-0 snap-start flex-col md:min-w-[200px] md:max-w-[320px] md:flex-1 md:basis-0">
                <header class="px-1 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="size-2 rounded-full {{ $dot[$stage->kind] ?? 'bg-ink-3' }}"></span>
                        <h2 class="text-[14px] font-semibold">{{ $stage->name }}</h2>
                        <span class="text-[13px] text-ink-3">{{ number_format($col['count']) }}</span>
                    </div>
                    <p class="mt-1 text-[12.5px] text-ink-3">
                        {{ $col['totals'] ? $money($col['totals']) : ($col['unvalued'] > 0 ? '' : 'No value yet') }}@if ($col['unvalued'] > 0){{ $col['totals'] ? ' · ' : '' }}{{ $col['unvalued'] }} not set @endif
                    </p>
                </header>
                <div data-stage="{{ $stage->id }}" class="min-h-0 flex-1 space-y-2.5 overflow-y-auto rounded-2xl bg-surface-2 p-2.5 transition">
                    @forelse ($col['deals'] as $deal)
                        <article @if ($canAct) draggable="true" data-deal="{{ $deal->id }}" title="Drag to another column to move this deal" @endif class="rise rounded-xl border border-line bg-surface p-3.5 transition hover:border-line-strong @if ($canAct) cursor-grab active:cursor-grabbing @endif" style="--i: {{ min($loop->index, 8) }}">
                            <a href="{{ route('deals.show', $deal) }}" draggable="false" class="-my-2 block py-2 text-[14px] font-semibold leading-snug hover:text-accent">{{ $deal->name }}</a>
                            <p class="mt-1 text-[14px] font-medium">{{ \App\Support\Money::format($deal->amount_cents, $deal->currency) }}@if ($deal->amount_cents !== null) <span class="text-[12px] font-normal text-ink-3">{{ strtolower($deal->amountLabel()) }}</span>@endif</p>
                            <p class="mt-1 truncate text-[12.5px] text-ink-3">{{ $deal->contact?->fullName() ?? 'No contact' }}@if ($deal->company) · {{ $deal->company->name }}@endif</p>
                            <div class="mt-3 flex items-center justify-between gap-2">
                                @if ($deal->owner)
                                    <span class="flex min-w-0 items-center gap-2 text-[12.5px] text-ink-2"><span class="av av-{{ $hue($deal->owner->name) }} grid size-6 shrink-0 place-items-center rounded-full text-[10px] font-semibold">{{ strtoupper(mb_substr($deal->owner->name, 0, 1)) }}</span><span class="truncate">{{ $deal->owner->name }}</span></span>
                                @else
                                    <span class="text-[12.5px] text-late">{{ __('Unassigned') }}</span>
                                @endif
                                @if ($canAct)
                                    <form method="post" action="{{ route('deals.move', $deal) }}" x-data="stageMove" class="shrink-0">
                                        @csrf
                                        <label class="sr-only" for="mv-{{ $deal->id }}">Move {{ $deal->name }} to</label>
                                        <select id="mv-{{ $deal->id }}" name="stage_id" title="Move this deal to another stage" @change="move" data-current="{{ $deal->stage_id }}" class="h-9 max-w-[112px] rounded-lg border border-transparent md:h-7 bg-transparent px-1.5 text-[12px] text-ink-3 outline-none transition hover:border-line hover:text-ink focus:border-accent">
                                            @foreach ($pipeline->stages as $s)<option value="{{ $s->id }}" data-kind="{{ $s->kind }}" data-name="{{ $s->name }}" @selected($s->id === $deal->stage_id)>{{ $s->id === $deal->stage_id ? $s->name : 'Move to '.$s->name }}</option>@endforeach
                                        </select>
                                    </form>
                                @endif
                            </div>
                        </article>
                    @empty
                        <p class="px-2 py-6 text-center text-[13px] text-ink-3">{{ __('No deals here.') }}</p>
                    @endforelse
                    @if ($col['count'] > $col['shown'])
                        @php($next = min(\App\Queries\DealBoard::MAX, $col['limit'] + \App\Queries\DealBoard::PAGE))
                        <div class="px-1 pb-1 pt-2 text-center text-[12.5px] text-ink-3">
                            <p>Showing {{ number_format($col['shown']) }} of {{ number_format($col['count']) }} deals</p>
                            @if ($col['limit'] < \App\Queries\DealBoard::MAX)
                                <a href="{{ request()->fullUrlWithQuery(['show' => $shown + [$col['stage']->id => $next]]) }}" class="mt-1.5 inline-flex h-8 items-center rounded-lg border border-line bg-surface px-3 font-medium text-ink-2 transition hover:bg-surface-3">Show {{ $next - $col['limit'] }} more</a>
                            @else
                                <p class="mt-1">{{ __('That is the most one column shows. Use the owner filter to narrow it.') }}</p>
                            @endif
                        </div>
                    @endif
                </div>
            </section>
        @endforeach
    </div>
</div>
@endsection
