@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'autocomplete' => null, 'autofocus' => false, 'required' => true])
@php
    // Sensible keyboard and length defaults per type; a caller can still override any of them.
    $defaults = match ($type) {
        'email' => ['inputmode' => 'email', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'maxlength' => 190],
        'password' => ['maxlength' => 72],
        default => [],
    };
@endphp
<div>
    <label for="{{ $name }}" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ $label }}@if ($required)<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span>@endif</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" @if ($hint || $errors->has($name)) aria-describedby="{{ trim(($errors->has($name) ? $name.'-err ' : '').($hint ? $name.'-hint' : '')) }}" @endif @error($name) aria-invalid="true" @enderror @if($value !== null) value="{{ $value }}" @endif
           @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif @if($required) required @endif @if($autofocus) autofocus @endif
           {{ $attributes->merge($defaults)->class(['h-11 w-full rounded-xl border bg-surface px-3.5 text-[14.5px] outline-none transition placeholder:text-ink-3 focus:border-accent', $errors->has($name) ? 'border-late' : 'border-line']) }}>
    @if ($hint)<p id="{{ $name }}-hint" class="mt-1.5 text-[12.5px] text-ink-3">{{ $hint }}</p>@endif
    @error($name)<p id="{{ $name }}-err" class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
</div>
