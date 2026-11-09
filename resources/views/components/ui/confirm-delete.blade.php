@props(['action', 'message', 'label' => 'Delete', 'method' => 'DELETE', 'confirm' => null])
{{-- Two steps without any script: "Delete" opens the question, the red button does it. --}}
<details class="relative">
    <summary class="inline-flex h-10 cursor-pointer list-none items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-3 transition hover:bg-surface-3 hover:text-late">{{ $label }}</summary>
    <form method="post" action="{{ $action }}" class="absolute end-0 z-10 mt-2 grid w-64 gap-3 rounded-2xl border border-line bg-surface p-4 shadow-pop">
        @csrf @if ($method !== 'POST') @method($method) @endif
        <p class="text-[13.5px] text-ink-2">{{ $message }}</p>
        <button type="submit" class="h-10 rounded-xl bg-late text-[14px] font-medium text-white transition hover:opacity-90">{{ $confirm ?? 'Yes, '.strtolower($label) }}</button>
    </form>
</details>
