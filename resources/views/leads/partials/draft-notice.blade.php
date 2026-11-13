{{-- Says who wrote a suggested draft. It is only text in the form below: nothing has been sent. --}}
@if (! empty($draft))
    <p class="rounded-xl bg-warn-soft px-3 py-2 text-[13px] text-ink-2" role="status">
        {{ str_starts_with($draft["label"], "saved reply") ? "Draft from" : "Draft by" }} <b class="text-ink">{{ $draft["label"] }}</b>. Read it, change it, then press Send. Nothing has been sent.
        @if (! empty($draft['note']))<span class="mt-1 block">{{ $draft['note'] }}</span>@endif
    </p>
@endif
