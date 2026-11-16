{{-- A handwritten note with an arrow, placed over a real screen. Position it with style="left:..%;top:..%" inside a position:relative figure.
     On narrow screens the notes drop below the picture as plain lines (see .note in site.scss). --}}
@props(['flip' => false])
<span {{ $attributes->class(['note', 'is-flip' => $flip]) }} aria-hidden="false">
    <span class="note-t">{{ $slot }}</span>
    <svg viewBox="0 0 64 48" aria-hidden="true" focusable="false"><path d="M4 8 C 22 2, 46 10, 56 36"/><path d="M45 31 L 56 37 L 58 24"/></svg>
</span>
