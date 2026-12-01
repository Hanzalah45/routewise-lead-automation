{{-- Writing to the customer from inside HizFlow. The email and WhatsApp boxes live on the full lead page; this block says so and links straight to them. --}}
@php
    $canMail = auth()->user()->canAct() && ! $lead->erased_at && \App\Actions\Leads\SendLeadEmail::canEmail($lead);
    $canChat = auth()->user()->canAct() && ! $lead->erased_at && app(\App\Services\Messaging\ConversationService::class)->canMessage($lead);
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
@endphp
@if ($canMail || $canChat)
<section class="mb-8 rounded-2xl bg-surface-2 px-4 py-3.5" aria-label="{{ __('Write from here') }}">
    <p class="text-[14px] font-medium">Write to {{ $lead->first_name ?: 'this person' }} from here</p>
    <p class="mt-0.5 text-[12.5px] text-ink-3">{{ __('The message is saved on this lead, and the record says whether it really went out. Suggested wording and saved replies are in the same box.') }}</p>
    <div class="mt-3 flex flex-wrap gap-2">
        @if ($canMail)<a href="{{ route('leads.show', $lead->uuid) }}#email" class="{{ $btn }}">Write an email</a>@endif
        @if ($canChat)<a href="{{ route('leads.show', $lead->uuid) }}#conversation" class="{{ $btn }}">Open the WhatsApp conversation</a>@endif
    </div>
</section>
@endif
