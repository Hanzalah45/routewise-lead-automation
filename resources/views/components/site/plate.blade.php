{{-- A real product screen in a frame. $pins are [x%, y%] positions of numbered markers (measured from the real page); the matching legend sits beside it. --}}
@props(['image', 'alt', 'pins' => [], 'eager' => false, 'sizes' => '(min-width: 992px) 620px, 100vw'])
@php
    // The real dimensions of the file, so the browser reserves the right space before the image loads (no layout shift).
    static $dimensions = [];
    $dimensions[$image] ??= (function () use ($image) {
        $size = @getimagesize(public_path("images/product/{$image}-2000.webp"));

        return $size ? [$size[0], $size[1]] : [2000, 1313];
    })();
    [$w, $h] = $dimensions[$image];
@endphp
<figure class="plate">
    <div class="plate-frame">
        <img src="{{ asset("images/product/{$image}-2000.webp") }}"
             srcset="{{ asset("images/product/{$image}-1000.webp") }} 1000w, {{ asset("images/product/{$image}-2000.webp") }} 2000w"
             sizes="{{ $sizes }}" width="{{ $w }}" height="{{ $h }}" alt="{{ $alt }}"
             @if($eager) fetchpriority="high" @else loading="lazy" decoding="async" @endif>
        @foreach($pins as $i => $pin)
            @if($pin)<span class="pin" style="left: {{ $pin[0] }}%; top: {{ $pin[1] }}%" aria-hidden="true">{{ $i + 1 }}</span>@endif
        @endforeach
    </div>
    @if($slot->isNotEmpty())
        <figcaption>{{ $slot }}</figcaption>
    @endif
</figure>
