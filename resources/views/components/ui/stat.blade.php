@props(['label', 'note' => null, 'alert' => false])
{{-- One number with its title and what it counts. The slot is the value. --}}
<div @class(['min-w-0 rounded-2xl border p-4', 'border-late/40 bg-late-soft' => $alert, 'border-line' => ! $alert])>
    <p class="text-[12.5px] font-medium text-ink-3">{{ $label }}</p>
    <div class="clock mt-1.5 text-[26px] font-semibold leading-8 tracking-tight">{{ $slot }}</div>
    @if ($note)<div class="mt-1 text-[12.5px] text-ink-3">{{ $note }}</div>@endif
</div>
