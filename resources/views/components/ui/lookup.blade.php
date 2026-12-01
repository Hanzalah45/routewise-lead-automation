@props(['name', 'label', 'kind', 'value' => null, 'text' => null, 'placeholder' => 'Type at least 2 letters to search', 'hint' => null, 'required' => false, 'wide' => false, 'compact' => false, 'uid' => null])
{{-- Search-as-you-type picker for records that are too many to list (contacts, companies, leads).
     Accessible combobox: arrows move, Enter chooses, Escape closes; the result count is read out politely. $value is the saved id, $text its label. --}}
@php($id = ($uid ?? $name).'-lookup')
<div @class(['sm:col-span-2' => $wide, 'w-56' => $compact]) x-data="lookup" data-url="{{ route('lookup', $kind) }}" data-value="{{ old($name, $value) }}" data-text="{{ old($name.'_text', $text) }}">
    <label for="{{ $id }}" class="{{ $compact ? 'sr-only' : 'mb-1.5 block text-[13px] font-medium text-ink-2' }}">{{ $label }}@if ($required)<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span>@endif</label>
    <input type="hidden" name="{{ $name }}" x-ref="field" value="{{ old($name, $value) }}">
    {{-- The label of the chosen record travels with the form, so after a validation error the box still shows who was chosen. --}}
    <input type="hidden" name="{{ $name }}_text" x-ref="label" value="{{ old($name.'_text', $text) }}">
    <div class="relative">
        <input id="{{ $id }}" type="text" role="combobox" autocomplete="off" x-ref="input" maxlength="100"
               aria-autocomplete="list" aria-controls="{{ $id }}-list" :aria-expanded="isOpen" :aria-activedescendant="activeId"
               @input="typed" @keydown="keys" @focus="focused" @blur="blurred" placeholder="{{ $placeholder }}"
               class="{{ $compact ? 'h-8 rounded-lg px-2.5 pe-8 text-[12.5px]' : 'h-11 rounded-xl px-3.5 pe-9 text-[14.5px]' }} w-full border bg-surface outline-none transition placeholder:text-ink-3 focus:border-accent {{ $errors->has($name) ? 'border-late' : 'border-line' }}">
        <button type="button" x-show="hasValue" x-cloak @click="clear" class="absolute end-2 top-1/2 grid size-7 -translate-y-1/2 place-items-center rounded-md text-ink-3 hover:bg-surface-3 hover:text-ink" aria-label="Clear {{ strtolower($label) }}">
            <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
        <ul id="{{ $id }}-list" role="listbox" x-show="isOpen" x-cloak aria-label="{{ $label }} results"
            class="absolute start-0 z-30 mt-1.5 max-h-72 w-full overflow-y-auto rounded-xl border border-line bg-surface p-1 shadow-pop">
            <template x-for="o in options" :key="o.value">
                <li role="option" :id="o.domId" :aria-selected="o.selected" @mousedown.prevent="pick" :data-value="o.value" :class="o.cls">
                    <span class="block truncate text-[14px] font-medium" x-text="o.label"></span>
                    <span class="block truncate text-[12.5px] text-ink-3" x-text="o.sub"></span>
                </li>
            </template>
            <li x-show="hasMessage" x-cloak class="px-3 py-2.5 text-[13px] text-ink-3" role="presentation" x-text="message"></li>
        </ul>
    </div>
    <p class="sr-only" role="status" aria-live="polite" x-text="announce"></p>
    @if ($hint)<p class="mt-1.5 text-[12.5px] text-ink-3">{{ $hint }}</p>@endif
    @error($name)<p class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
</div>
