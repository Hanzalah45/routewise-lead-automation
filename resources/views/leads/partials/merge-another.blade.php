{{-- Merge any other lead into this one by hand, and undo a recent merge. This lead stays; the picked lead's history moves here. --}}
@php
    $canMerge = auth()->user()->canAct() && ! $lead->erased_at && ! in_array($lead->status, [\App\Models\Lead::STATUS_DUPLICATE, \App\Models\Lead::STATUS_SPAM], true);
    $recent = \App\Models\LeadMerge::where('survivor_id', $lead->id)->whereNull('undone_at')->where('created_at', '>=', now()->subDays(\App\Models\LeadMerge::DAYS))->orderByDesc('id')->get();
@endphp
@if ($canMerge || $recent->isNotEmpty())
    <section class="mb-8" aria-label="{{ __('Merge leads') }}">
        <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Same person twice?') }}</h2>
        @if ($canMerge)
            <details class="mt-2 rounded-2xl bg-surface-2 px-4 py-3" x-data="closer" @keydown.escape="close">
                <summary class="cursor-pointer list-none text-[13.5px] font-medium text-ink-2">{{ __('Merge another lead into this one') }}</summary>
                <form method="post" action="{{ route('leads.merge-another', $lead->uuid) }}" class="mt-3 grid gap-3" novalidate>@csrf
                    <x-ui.lookup name="other" uid="merge-other" label="{{ __('Lead to merge into this one') }}" kind="leads" placeholder="{{ __('Search name, email or phone') }}" hint="{{ __('This lead stays. The one you pick moves its history, messages and follow-ups here, and its own page is removed. You can undo it for 30 days.') }}"/>
                    <button type="submit" class="h-10 rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Merge into this lead') }}</button>
                </form>
            </details>
        @endif
        @foreach ($recent as $m)
            <div class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-surface-2 px-4 py-3">
                <p class="min-w-0 text-[13px] text-ink-2"><span class="font-medium">{{ $m->name() }}</span> was merged into this lead by {{ $m->merged_by ?? 'someone' }}, {{ app(\App\Support\WorkspaceTime::class)->show($m->created_at, 'j M Y, H:i') }}.</p>
                @if ($canMerge)
                    <x-ui.confirm-delete :action="route('leads.merge-undo', [$lead->uuid, $m->id])" method="POST" :message="$m->name().' comes back as a separate lead with its own history, messages and follow-ups. What was written on this lead after the merge stays here.'" label="{{ __('Undo merge') }}" confirm="{{ __('Yes, undo the merge') }}"/>
                @endif
            </div>
        @endforeach
    </section>
@endif
