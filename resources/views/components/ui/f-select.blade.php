@props(['name', 'label', 'hint' => null, 'wide' => false, 'required' => false])
<div @class(['sm:col-span-2' => $wide])>
    <label for="{{ $name }}" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ $label }}@if ($required)<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span>@endif</label>
    <select id="{{ $name }}" name="{{ $name }}" @if ($hint || $errors->has($name)) aria-describedby="{{ trim(($errors->has($name) ? $name.'-err ' : '').($hint ? $name.'-hint' : '')) }}" @endif @error($name) aria-invalid="true" @enderror @if ($required) required aria-required="true" @endif {{ $attributes->class(['h-11 w-full rounded-xl border bg-surface px-3 text-[14.5px] outline-none transition focus:border-accent', $errors->has($name) ? 'border-late' : 'border-line']) }}>{{ $slot }}</select>
    @if ($hint)<p id="{{ $name }}-hint" class="mt-1.5 text-[12.5px] text-ink-3">{{ $hint }}</p>@endif
    @error($name)<p id="{{ $name }}-err" class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
</div>
