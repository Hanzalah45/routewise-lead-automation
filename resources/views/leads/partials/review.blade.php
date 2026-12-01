{{-- Ask a customer for a review. Shown for a lead closed as "Became a customer", once a review link is saved. The request lands in the message box; a person sends it. --}}
@php
    $reviews = app(\App\Services\Leads\ReviewRequests::class);
    $show = auth()->user()->canAct() && $lead->closed_reason === 'customer' && ! $lead->erased_at && \App\Services\Leads\ReviewRequests::link();
    $blocked = $show ? $reviews->blocker($lead) : null;
@endphp
@if ($lead->review_requested_at || $show)
<section class="mb-8 rounded-2xl bg-surface-2 px-4 py-3.5" aria-label="{{ __('Review') }}">
    <p class="text-[14px] font-medium">{{ __('Review') }}</p>
    @if ($lead->review_requested_at)<p class="mt-0.5 text-[12.5px] text-ink-3">Asked {{ $lead->review_requested_at->diffForHumans() }} ({{ $lead->review_requested_at->format('j M Y') }}).</p>@endif
    @if ($show)
        @if ($blocked)
            <p class="mt-1 text-[13px] text-ink-2">{{ $blocked }}</p>
        @else
            <p class="mt-0.5 text-[12.5px] text-ink-3">{{ __('A good moment to ask this customer. The request appears in the message box for you to read and send.') }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach (['email' => 'Write it as an email', 'whatsapp' => 'Write it for WhatsApp'] as $ch => $label)
                    <form method="post" action="{{ route('leads.review-draft', $lead->uuid) }}">@csrf<input type="hidden" name="channel" value="{{ $ch }}"><button type="submit" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ $label }}</button></form>
                @endforeach
            </div>
        @endif
    @endif
</section>
@endif
