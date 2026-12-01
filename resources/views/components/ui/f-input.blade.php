@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'wide' => false, 'required' => false, 'id' => null])
@php($id ??= $name)
<div @class(['sm:col-span-2' => $wide])>
    <label for="{{ $id }}" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ $label }}@if ($required)<span class="text-late" aria-hidden="true"> *</span><span class="sr-only"> {{ __('(required)') }}</span>@endif</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @if ($hint || $errors->has($name)) aria-describedby="{{ trim(($errors->has($name) ? $id.'-err ' : '').($hint ? $id.'-hint' : '')) }}" @endif @error($name) aria-invalid="true" @enderror @if ($type !== 'password') value="{{ old($name, $value) }}" @endif @if ($required) required aria-required="true" @endif
           {{ $attributes->class(['h-11 w-full rounded-xl border bg-surface px-3.5 text-[14.5px] outline-none transition placeholder:text-ink-3 focus:border-accent', $errors->has($name) ? 'border-late' : 'border-line']) }}>
    @if ($hint)<p id="{{ $id }}-hint" class="mt-1.5 text-[12.5px] text-ink-3">{{ $hint }}</p>@endif
    @error($name)<p id="{{ $id }}-err" class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
</div>
