{{-- Says who wrote a suggested draft. It is only text in the form below: nothing has been sent. --}}
@if (! empty($draft))
    <p class="rounded-xl bg-warn-soft px-3 py-2 text-[13px] text-ink-2" role="status">
        @if (($draft["kind"] ?? null) === "review")<b class="text-ink">{{ __('Review request') }}</b> written for you.@elseif (($draft["kind"] ?? null) === "rebook")<b class="text-ink">{{ __('New-time offer') }}</b> written for you.@else{{ str_starts_with($draft["label"], "saved reply") ? "Draft from" : "Draft by" }} <b class="text-ink">{{ $draft["label"] }}</b>.@endif Read it, change it, then press Send. Nothing has been sent.
        @if (! empty($draft['note']))<span class="mt-1 block">{{ $draft['note'] }}</span>@endif
    </p>
@endif
