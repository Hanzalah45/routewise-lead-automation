@props(['action', 'message', 'label' => 'Delete', 'method' => 'DELETE', 'confirm' => null])
{{-- Two steps: "Delete" opens the question; the red button does it; "Keep it" closes the question. --}}
<details class="relative" x-data="closer" @keydown.escape="close">
    <summary class="inline-flex h-10 cursor-pointer list-none items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-3 transition hover:bg-surface-3 hover:text-late">{{ $label }}</summary>
    <form method="post" action="{{ $action }}" class="absolute end-0 z-10 mt-2 grid w-[min(16rem,calc(100vw-2rem))] gap-3 rounded-2xl border border-line bg-surface p-4 shadow-pop">
        @csrf @if ($method !== 'POST') @method($method) @endif
        <p class="text-[13.5px] text-ink-2">{{ $message }}</p>
        <button type="submit" class="h-10 rounded-xl bg-late text-[14px] font-medium text-late-ink transition hover:opacity-90">{{ $confirm ?? 'Yes, '.strtolower($label) }}</button>
        <button type="button" @click="close" class="h-9 rounded-xl text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">Keep it</button>
    </form>
</details>
