@props(['page', 'noun' => 'results'])
{{-- "Showing 26 to 50 of 1,203 leads", previous / numbered pages / next, and how many rows a page. $page is a length-aware paginator. --}}
@php
    $last = $page->lastPage();
    $cur = $page->currentPage();
    $nums = collect([1, $last, $cur - 1, $cur, $cur + 1])->filter(fn ($n) => $n >= 1 && $n <= $last)->unique()->sort()->values();
    $link = 'inline-flex h-9 min-w-9 items-center justify-center rounded-lg px-2.5 text-[13px] font-medium transition';
    $size = \App\Support\Paging::size();
@endphp
@if ($page->total() > 0)
<nav class="sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-line bg-surface/95 px-5 py-3 text-[13px] backdrop-blur md:px-8" aria-label="{{ __('Pages') }}">
    <p class="text-ink-2">{!! __('Showing :first to :last of :total :noun', ['first' => '<span class="clock font-medium text-ink">'.number_format($page->firstItem()).'</span>', 'last' => '<span class="clock font-medium text-ink">'.number_format($page->lastItem()).'</span>', 'total' => '<span class="clock font-medium text-ink">'.number_format($page->total()).'</span>', 'noun' => e(__($noun))]) !!}</p>
    @if ($last > 1)
    <ul class="flex items-center gap-1" role="list">
        <li>@if ($page->onFirstPage())<span class="{{ $link }} text-ink-3" aria-disabled="true">{{ __('Previous') }}</span>@else<a href="{{ $page->previousPageUrl() }}" rel="prev" class="{{ $link }} text-ink-2 hover:bg-surface-3">{{ __('Previous') }}</a>@endif</li>
        @foreach ($nums as $i => $n)
            @if ($i > 0 && $n - $nums[$i - 1] > 1)<li class="px-1 text-ink-3" aria-hidden="true">…</li>@endif
            <li>@if ($n === $cur)<span class="{{ $link }} bg-accent-soft text-accent" aria-current="page">{{ $n }}</span>@else<a href="{{ $page->url($n) }}" class="{{ $link }} text-ink-2 hover:bg-surface-3" aria-label="{{ __('Page :n', ['n' => $n]) }}">{{ $n }}</a>@endif</li>
        @endforeach
        <li>@if ($page->hasMorePages())<a href="{{ $page->nextPageUrl() }}" rel="next" class="{{ $link }} text-ink-2 hover:bg-surface-3">{{ __('Next') }}</a>@else<span class="{{ $link }} text-ink-3" aria-disabled="true">{{ __('Next') }}</span>@endif</li>
    </ul>
    @endif
    <p class="flex items-center gap-1.5 text-ink-3">{{ __('Rows per page') }}
        @foreach (\App\Support\Paging::SIZES as $n)
            <a href="{{ request()->fullUrlWithQuery(['per_page' => $n, 'page' => 1]) }}" class="{{ $link }} {{ $size === $n ? 'bg-surface-3 text-ink' : 'text-ink-2 hover:bg-surface-3' }}" @if ($size === $n) aria-current="true" @endif>{{ $n }}</a>
        @endforeach
    </p>
</nav>
@endif
