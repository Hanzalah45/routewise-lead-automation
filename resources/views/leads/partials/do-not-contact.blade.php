{{-- A person who asked to be left alone: a notice with "Allow contact again", or the quiet "Do not contact" button. --}}
@php
    $canAskDnc = auth()->user()->canAct() && ! $lead->erased_at && (filled($lead->email_normalized) || filled($lead->phone_e164));
    $onList = \App\Models\ContactBlock::matches($lead->email_normalized, $lead->phone_e164);
@endphp
@if ($onList || $lead->consent === false)
    <section class="mb-8 rounded-2xl bg-late-soft px-4 py-3.5" aria-label="{{ __('Do not contact') }}" role="status">
        <p class="text-[14px] font-medium text-late">{{ $onList ? 'Do not contact' : 'Did not agree to be contacted' }}</p>
        <p class="mt-0.5 text-[12.5px] text-ink-2">{{ $onList ? 'This person asked to be left alone. Nothing can be sent to them from HizFlow.' : 'This enquiry says the person did not agree to be contacted, so nothing can be sent to them from HizFlow.' }}</p>
        @if ($canAskDnc && $onList)
            <div class="mt-3"><x-ui.confirm-delete :action="route('leads.allow-contact', $lead->uuid)" method="POST" message="{{ __('This person is taken off the do-not-contact list. Email can be sent again; WhatsApp needs their agreement first. Only do this if they asked you to.') }}" label="{{ __('Allow contact again') }}" confirm="{{ __('Yes, allow contact') }}"/></div>
        @endif
    </section>
@elseif ($canAskDnc)
    <section class="mb-8" aria-label="{{ __('Do not contact') }}">
        <details class="rounded-2xl bg-surface-2 px-4 py-3" x-data="closer" @keydown.escape="close">
            <summary class="cursor-pointer list-none text-[13.5px] font-medium text-ink-2">{{ __('Do not contact this person') }}</summary>
            <form method="post" action="{{ route('leads.do-not-contact', $lead->uuid) }}" class="mt-3 grid gap-3" novalidate>@csrf
                <p class="text-[12.5px] text-ink-3">{{ __('Use this when they asked to be left alone. Their email and phone go on the do-not-contact list, planned follow-ups are cancelled, and nothing can be sent to them from HizFlow. The lead and its history stay.') }}</p>
                <label for="dnc-reason" class="sr-only">{{ __('Reason (optional)') }}</label>
                <input id="dnc-reason" name="reason" maxlength="200" placeholder="{{ __('Reason, e.g. asked by phone (optional)') }}" class="h-10 rounded-xl border border-line bg-surface px-3.5 text-[14px] outline-none placeholder:text-ink-3 focus:border-accent">
                <button type="submit" class="h-10 rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-late transition hover:bg-surface-3">{{ __('Put on the do-not-contact list') }}</button>
            </form>
        </details>
    </section>
@endif
