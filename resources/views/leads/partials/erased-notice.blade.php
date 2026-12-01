{{-- Shown when this person asked for their data to be erased: nothing that identifies them is left, the counts and times are. --}}
@if ($lead->erased_at)
    <p class="mb-6 rounded-2xl bg-surface-2 px-4 py-3 text-[13.5px] text-ink-2" role="status"><b class="font-medium text-ink">{{ __('Personal data erased') }}</b> on {{ $lead->erased_at->format('j M Y') }}, at the person's request. This lead stays in your counts and reply times, without anything that identifies them.</p>
@endif
