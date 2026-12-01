@props(['action', 'message', 'label' => 'Delete', 'method' => 'DELETE', 'confirm' => null])
{{-- Two steps: "Delete" opens the question; the red button does it; "Keep it" (or a tap outside, or Escape) closes the question.
     The question is a card in the middle of the screen with the page dimmed behind it, so it can never run off an edge whichever side the button is on. --}}
<details class="relative" x-data="closer" @keydown.escape="close">
    <summary class="inline-flex h-10 cursor-pointer list-none items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-3 transition hover:bg-surface-3 hover:text-late">{{ $label }}</summary>
    <button type="button" @click="close" class="fixed inset-0 z-40 cursor-default bg-ink/25" aria-label="{{ __('Close without doing anything') }}" tabindex="-1"></button>
    <form method="post" action="{{ $action }}" role="alertdialog" class="fixed inset-x-4 top-1/3 z-50 mx-auto grid max-w-sm gap-3 rounded-2xl border border-line bg-surface p-5 shadow-pop">
        @csrf @if ($method !== 'POST') @method($method) @endif
        <p class="text-[14px] text-ink-2">{{ $message }}</p>
        <button type="submit" class="h-11 rounded-xl bg-late text-[14px] font-medium text-late-ink transition hover:opacity-90">{{ $confirm ?? 'Yes, '.strtolower($label) }}</button>
        <button type="button" @click="close" class="h-10 rounded-xl text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Keep it') }}</button>
    </form>
</details>
