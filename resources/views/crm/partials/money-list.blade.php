{{-- A per-currency total such as "USD 1,500 · EUR 200", or a dash when there is none. --}}
@forelse ($totals as $currency => $cents){{ \App\Support\Money::format($cents, $currency) }}@if (! $loop->last) · @endif @empty<span class="text-ink-3">{{ __('None') }}</span>@endforelse
