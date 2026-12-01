{{-- After a no-show: offer a new time. The offer lands in the email box for a person to read and send. --}}
@php
    $missed = auth()->user()->canAct() && ! $lead->erased_at ? \App\Http\Controllers\RebookDraftController::missed($lead) : null;
@endphp
@if ($missed)
<section class="mb-8 rounded-2xl bg-surface-2 px-4 py-3.5" aria-label="{{ __('Missed meeting') }}">
    <p class="text-[14px] font-medium">{{ __('Missed meeting') }}</p>
    <p class="mt-0.5 text-[12.5px] text-ink-3">{{ $lead->first_name ?: 'This person' }} did not come to "{{ $missed->title }}" ({{ app(\App\Support\WorkspaceTime::class)->show($missed->starts_at, 'j M') }}). A follow-up task was planned for you.</p>
    <form method="post" action="{{ route('leads.rebook-draft', $lead->uuid) }}" class="mt-3">@csrf<button type="submit" class="inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Write an email offering a new time') }}</button></form>
</section>
@endif
