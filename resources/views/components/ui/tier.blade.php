@props(['tier'])
{{-- Hot, warm or cold as a dot and a word. Used where the calculated tier or a hand-set temperature is shown. --}}
@php($dot = ['hot' => 'bg-late', 'warm' => 'bg-warn', 'cold' => 'bg-ink-3'][$tier] ?? 'bg-ink-3')
<span class="inline-flex items-center gap-1.5 rounded-full bg-surface-3 px-2.5 py-1 text-[12.5px] font-medium text-ink-2"><span class="size-2 rounded-full {{ $dot }}" aria-hidden="true"></span>{{ ucfirst((string) $tier) }}</span>
