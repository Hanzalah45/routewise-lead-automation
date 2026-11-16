{{-- A real product screen without a frame: the page decides how it is clipped. Real dimensions are read from the file so there is no layout shift. --}}
@props(['image', 'alt', 'eager' => false, 'sizes' => '(min-width: 992px) 620px, 100vw'])
@php
    static $dimensions = [];
    $dimensions[$image] ??= (function () use ($image) {
        $size = @getimagesize(public_path("images/product/{$image}-2000.webp"));

        return $size ? [$size[0], $size[1]] : [2000, 1313];
    })();
    [$w, $h] = $dimensions[$image];
@endphp
<img src="{{ asset("images/product/{$image}-2000.webp") }}"
     srcset="{{ asset("images/product/{$image}-1000.webp") }} 1000w, {{ asset("images/product/{$image}-2000.webp") }} 2000w"
     sizes="{{ $sizes }}" width="{{ $w }}" height="{{ $h }}" alt="{{ $alt }}"
     @if($eager) fetchpriority="high" @else loading="lazy" decoding="async" @endif {{ $attributes }}>
