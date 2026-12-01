{{-- Same person, more than one enquiry: a later one linked as a duplicate, or an earlier lead that has duplicates. Merging keeps everything and leaves one lead. --}}
@php
    $isDup = $lead->status === \App\Models\Lead::STATUS_DUPLICATE && $lead->duplicate_of_id;
    $original = $isDup ? \App\Models\Lead::visible()->find($lead->duplicate_of_id) : null;
    $dups = $isDup ? collect() : \App\Models\Lead::visible()->where('duplicate_of_id', $lead->id)->where('status', \App\Models\Lead::STATUS_DUPLICATE)->orderBy('id')->get();
    $canMerge = auth()->user()->canAct() && ! $lead->erased_at;
@endphp
@if ($isDup)
    <section class="mb-8 rounded-2xl bg-surface-2 px-4 py-3.5" aria-label="{{ __('Duplicate') }}" role="status">
        <p class="text-[14px] font-medium">{{ __('Same person as an earlier lead') }}</p>
        <p class="mt-0.5 text-[12.5px] text-ink-3">This enquiry came in after {{ $original ? $original->fullName() : 'another lead' }} and was linked to it. It is not counted in your reports.</p>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            @if ($original)<a href="{{ route('leads.focus', $original->uuid) }}" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">Open the earlier lead</a>@endif
            @if ($canMerge && $original)
                <x-ui.confirm-delete :action="route('leads.merge', $lead->uuid)" method="POST" message="{{ __('Everything on this lead (history, messages, follow-ups, what they wrote) moves to the earlier lead, and this lead is removed. You can undo the merge for 30 days.') }}" label="{{ __('Merge into the earlier lead') }}" confirm="{{ __('Yes, merge') }}"/>
            @endif
        </div>
    </section>
@elseif ($dups->isNotEmpty())
    <section class="mb-8 rounded-2xl bg-surface-2 px-4 py-3.5" aria-label="{{ __('Duplicates') }}">
        <p class="text-[14px] font-medium">{{ $dups->count() }} later {{ $dups->count() === 1 ? 'enquiry' : 'enquiries' }} from the same person</p>
        <ul class="mt-2 grid gap-1.5" role="list">
            @foreach ($dups as $d)
                <li class="text-[13px] text-ink-2"><a href="{{ route('leads.focus', $d->uuid) }}" class="font-medium underline">{{ app(\App\Support\WorkspaceTime::class)->show($d->received_at, 'j M Y, H:i') }}</a>@if (filled($d->message)): {{ \Illuminate\Support\Str::limit(trim((string) $d->message), 90) }}@endif</li>
            @endforeach
        </ul>
        @if ($canMerge)
            <div class="mt-3">
                <x-ui.confirm-delete :action="route('leads.merge-duplicates', $lead->uuid)" method="POST" :message="'The '.$dups->count().' later '.($dups->count() === 1 ? 'enquiry moves' : 'enquiries move').' into this lead: their history, messages and follow-ups, and what they wrote is kept as a note. The extra leads are removed. You can undo each merge for 30 days.'" label="{{ __('Merge into this lead') }}" confirm="{{ __('Yes, merge') }}"/>
            </div>
        @endif
    </section>
@endif
