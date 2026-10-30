{{-- Says who wrote a suggested draft. It is only text in the form below: nothing has been sent. --}}
@if(! empty($draft))
    <div class="notice mb-2 fs-sm" role="status">
        Draft by <b>{{ $draft['label'] }}</b>. Read it, change it, then press Send. Nothing has been sent.
        @if(! empty($draft['note']))<div class="mt-1">{{ $draft['note'] }}</div>@endif
    </div>
@endif
