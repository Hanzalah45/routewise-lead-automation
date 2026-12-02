@props([
    'labels',                  // one full name per column, shown in the tooltip and the table
    'short' => null,           // the short names under the axis
    'series',                  // [['name' => '', 'color' => 'bg-chart-1', 'values' => []], ...] in a fixed order
    'stacked' => false,
    'summary',                 // what a person who cannot see the chart is told
    'empty' => null,
    'column' => null,          // heading of the first table column
])
{{-- A column chart made of plain boxes (the page's security rules allow no chart script). Hover or focus a column to read it;
     the same numbers are in the table underneath. --}}
@php
    $count = count($labels);
    $short ??= $labels;
    $peaks = [];
    for ($i = 0; $i < $count; $i++) {
        $values = array_map(fn ($s) => (int) $s['values'][$i], $series);
        $peaks[] = $stacked ? array_sum($values) : max($values ?: [0]);
    }
    $peak = max($peaks ?: [0]);
    // The top of the scale is a round number, so the grid lines read as 0, half and all.
    $step = $peak <= 4 ? 4 : (10 ** (int) floor(log10($peak)));
    $top = (int) max(4, ceil($peak / $step) * $step);   // never 0: an empty chart still has a scale
    $top = $top % 2 ? $top + 1 : $top;
    $every = max(1, (int) ceil($count / 8));
@endphp
<div {{ $attributes->merge(['class' => 'min-w-0']) }}>
    @if (count($series) > 1)
        <ul class="mb-3 flex flex-wrap gap-4 text-[12px] text-ink-2" role="list">
            @foreach ($series as $s)<li class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm {{ $s['color'] }}" aria-hidden="true"></span>{{ $s['name'] }}</li>@endforeach
        </ul>
    @endif
    <div class="flex gap-2">
        <div class="flex h-44 flex-col justify-between text-end text-[11px] leading-none text-ink-3" aria-hidden="true"><span class="clock">{{ number_format($top) }}</span><span class="clock">{{ number_format($top / 2) }}</span><span class="clock">0</span></div>
        <div class="min-w-0 flex-1">
            <div class="relative h-44" role="img" aria-label="{{ $summary }}">
                <div class="pointer-events-none absolute inset-x-0 top-0 border-t border-line"></div>
                <div class="pointer-events-none absolute inset-x-0 top-1/2 border-t border-line"></div>
                <div class="pointer-events-none absolute inset-x-0 bottom-0 border-t border-line-strong"></div>
                <div class="relative flex h-full items-end gap-[3px]">
                    @for ($i = 0; $i < $count; $i++)
                        <div class="group relative flex h-full min-w-0 flex-1 items-end justify-center rounded-t hover:bg-surface-3/60" tabindex="0">
                            @if ($stacked)
                                <div class="flex h-full w-full max-w-6 flex-col-reverse justify-start gap-[2px]">
                                    @php($last = collect($series)->keys()->filter(fn ($k) => $series[$k]['values'][$i] > 0)->last())
                                    @foreach ($series as $k => $s)
                                        @if ($s['values'][$i] > 0)<span class="block w-full shrink-0 {{ $s['color'] }} {{ $k === $last ? 'rounded-t' : '' }}" style="height: {{ round($s['values'][$i] / $top * 100, 2) }}%"></span>@endif
                                    @endforeach
                                </div>
                            @else
                                <div class="flex h-full w-full items-end justify-center gap-[2px]">
                                    @foreach ($series as $s)<span class="block w-full max-w-4 rounded-t {{ $s['color'] }}" style="height: {{ round($s['values'][$i] / $top * 100, 2) }}%"></span>@endforeach
                                </div>
                            @endif
                            <div class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-lg border border-line bg-surface px-3 py-2 text-[12px] shadow-pop group-hover:block group-focus:block {{ $i < $count / 2 ? 'start-0' : 'end-0' }}">
                                <b class="block font-medium">{{ $labels[$i] }}</b>
                                @foreach ($series as $s)<span class="flex items-center gap-1.5 text-ink-2"><span class="size-2 rounded-sm {{ $s['color'] }}"></span>{{ $s['name'] }} <b class="clock ms-auto ps-3 text-ink">{{ number_format($s['values'][$i]) }}</b></span>@endforeach
                            </div>
                        </div>
                    @endfor
                </div>
                @if ($peak === 0 && $empty)<p class="pointer-events-none absolute inset-0 grid place-items-center text-[13px] text-ink-3">{{ $empty }}</p>@endif
            </div>
            <div class="mt-1 flex gap-[3px] text-[11px] text-ink-3" aria-hidden="true">@foreach ($short as $i => $text)<span class="min-w-0 flex-1 overflow-visible whitespace-nowrap text-center">{{ $i % $every === 0 ? $text : '' }}</span>@endforeach</div>
        </div>
    </div>
    <details class="mt-2"><summary class="cursor-pointer text-[13px] font-medium text-accent">{{ __('Show the numbers') }}</summary>
        <div class="mt-2 max-h-72 overflow-auto"><table class="w-full text-[13px]">
            <thead><tr class="border-b border-line text-[12px] uppercase tracking-wide text-ink-3"><th class="py-2 text-start font-medium">{{ $column ?? __('Day') }}</th>@foreach ($series as $s)<th class="py-2 text-end font-medium">{{ $s['name'] }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($labels as $i => $label)<tr class="border-b border-line"><td class="py-1.5">{{ $label }}</td>@foreach ($series as $s)<td class="clock py-1.5 text-end">{{ number_format($s['values'][$i]) }}</td>@endforeach</tr>@endforeach</tbody>
        </table></div>
    </details>
</div>
