@props(['rows', 'color' => 'bg-chart-1', 'empty' => null])
{{-- Horizontal bars, one value each, longest = the biggest. rows: [['label' => '', 'value' => 0, 'text' => null, 'note' => null, 'href' => null]] --}}
@php($max = max(1, collect($rows)->max('value') ?? 0))
<ul {{ $attributes->merge(['class' => 'grid gap-3']) }} role="list">
    @forelse ($rows as $row)
        <li>
            <div class="flex items-baseline justify-between gap-3 text-[13.5px]">
                @if (! empty($row['href']))<a href="{{ $row['href'] }}" class="min-w-0 truncate font-medium text-accent hover:underline">{{ $row['label'] }}</a>@else<span class="min-w-0 truncate font-medium">{{ $row['label'] }}</span>@endif
                <span class="shrink-0"><b class="clock">{{ $row['text'] ?? number_format($row['value']) }}</b>@if (! empty($row['note'])) <span class="text-ink-3">· {{ $row['note'] }}</span>@endif</span>
            </div>
            <div class="mt-1 h-2 overflow-hidden rounded-full bg-surface-3" aria-hidden="true"><div class="h-full rounded-full {{ $row['color'] ?? $color }}" style="width: {{ round($row['value'] / $max * 100, 2) }}%"></div></div>
        </li>
    @empty
        <li class="text-[13.5px] text-ink-3">{{ $empty }}</li>
    @endforelse
</ul>
