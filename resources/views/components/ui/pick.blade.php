@props(['name', 'label', 'options', 'value' => null])
{{-- A filter dropdown in the product's own style. $options is value => text and must contain '' for the "any" choice.
     Without a choice the first option is shown. Picking one sends the surrounding form. Keys: arrows, Enter, Escape. --}}
@php
    $value = (string) ($value ?? '');
    $options = collect($options)->mapWithKeys(fn ($text, $key) => [(string) $key => $text])->all();
    $current = $options[$value] ?? reset($options);
    $active = $value !== '' && isset($options[$value]);
@endphp
<div x-data="pick" class="relative" @keydown="keys" @click.outside="close">
    <input type="hidden" name="{{ $name }}" value="{{ $active ? $value : '' }}" x-ref="field">
    <button type="button" x-ref="button" @click="toggle" aria-haspopup="listbox" :aria-expanded="isOpen" aria-label="{{ $label }}: {{ $current }}"
            class="inline-flex h-10 max-w-[220px] items-center gap-2 rounded-xl border px-3.5 text-[13.5px] font-medium outline-none transition focus-visible:border-accent {{ $active ? 'border-accent bg-accent-soft text-accent' : 'border-line bg-surface text-ink-2 hover:border-line-strong hover:text-ink' }}">
        <span class="truncate" x-text="text">{{ $current }}</span>
        <svg viewBox="0 0 24 24" class="size-3.5 shrink-0 opacity-70" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
    </button>
    <ul x-show="isOpen" x-cloak role="listbox" aria-label="{{ $label }}" tabindex="-1" x-ref="list"
        class="absolute start-0 z-30 mt-1.5 max-h-72 min-w-full max-w-[280px] overflow-y-auto rounded-xl border border-line bg-surface p-1 shadow-pop">
        @if (count($options) > 12)
            <li role="presentation" class="sticky top-0 bg-surface p-1 pb-1.5"><input type="search" x-ref="find" @input="find" placeholder="Search {{ strtolower($label) }}" aria-label="Search the list of {{ strtolower($label) }}" class="h-9 w-full rounded-lg border border-line bg-surface-2 px-3 text-[13px] outline-none focus:border-accent"></li>
        @endif
        @foreach ($options as $key => $text)
            <li role="option" tabindex="-1" data-value="{{ $key }}" aria-selected="{{ (string) $key === ($active ? $value : '') ? 'true' : 'false' }}" @click="choose"
                class="flex cursor-pointer items-center justify-between gap-6 whitespace-nowrap rounded-lg px-3 py-2 text-[13.5px] outline-none transition-colors hover:bg-surface-3 focus:bg-surface-3 {{ (string) $key === ($active ? $value : '') ? 'font-medium text-accent' : 'text-ink' }}">
                <span>{{ $text }}</span>
                @if ((string) $key === ($active ? $value : ''))<svg viewBox="0 0 24 24" class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg>@endif
            </li>
        @endforeach
    </ul>
</div>
