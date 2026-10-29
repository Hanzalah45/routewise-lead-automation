{{-- A real product screen in a frame. $pins are [x%, y%] positions of numbered markers; the matching legend sits beside it. --}}
@props(['image', 'alt', 'pins' => [], 'eager' => false, 'sizes' => '(min-width: 992px) 58vw, 100vw', 'height' => 1000])
<figure class="plate">
    <div class="plate-frame">
        <img src="{{ asset("images/product/{$image}-1600.webp") }}"
             srcset="{{ asset("images/product/{$image}-800.webp") }} 800w, {{ asset("images/product/{$image}-1600.webp") }} 1600w"
             sizes="{{ $sizes }}" width="1600" height="{{ $height }}" alt="{{ $alt }}"
             @if($eager) fetchpriority="high" @else loading="lazy" decoding="async" @endif>
        @foreach($pins as $i => [$x, $y])
            <span class="pin" style="left: {{ $x }}%; top: {{ $y }}%" aria-hidden="true">{{ $i + 1 }}</span>
        @endforeach
    </div>
    @if($slot->isNotEmpty())
        <figcaption>{{ $slot }}</figcaption>
    @endif
</figure>
