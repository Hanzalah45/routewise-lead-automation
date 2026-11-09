@props(['kind' => 'primary'])
<button {{ $attributes->merge(['type' => 'submit'])->class(['inline-flex h-11 w-full items-center justify-center rounded-xl text-[14.5px] font-medium transition active:scale-[.99]', 'bg-accent text-accent-ink hover:opacity-90' => $kind === 'primary', 'border border-line-strong bg-surface text-ink hover:bg-surface-2' => $kind === 'secondary']) }}>{{ $slot }}</button>
