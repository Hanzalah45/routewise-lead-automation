@extends('layouts.shell')
@section('title', $lead->fullName())

@php
    $canRetry = $lead->canRetry();
    $canAct = auth()->user()->canAct();
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $in = 'h-9 w-full rounded-lg border border-line bg-surface px-2.5 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:border-accent';
    $initials = strtoupper(mb_substr($lead->first_name ?: ($lead->email ?? '?'), 0, 1)).strtoupper(mb_substr($lead->last_name ?? '', 0, 1));
    $none = '<span class="text-ink-3">Not given</span>';
    $chip = 'rounded-full px-2 py-0.5 text-[12px] font-medium';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    @if ($lead->erased_at)<div class="px-5 pt-5 md:px-8">@include('leads.partials.erased-notice')</div>@endif
    <header class="flex shrink-0 flex-wrap items-start justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-4 md:px-8">
        <div class="min-w-0">
            <a href="{{ route('leads.list') }}" class="-my-3 inline-block py-3 text-[13px] text-ink-3 transition hover:text-ink"><svg viewBox="0 0 24 24" class="me-1 inline size-3.5 -translate-y-px rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>All leads</a>
            <div class="mt-3 flex items-center gap-4">
                <span class="av av-{{ crc32($lead->fullName()) % 6 }} grid size-14 shrink-0 place-items-center rounded-full text-[18px] font-semibold" aria-hidden="true">{{ $initials }}</span>
                <div class="min-w-0">
                    <h1 class="break-words text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ $lead->fullName() }}</h1>
                    <div class="mt-1.5 flex flex-wrap items-center gap-2"><x-ui.tier :tier="$lead->tier"/><x-ui.status :status="$lead->status"/><span class="text-[13.5px] text-ink-3">{{ collect([$lead->job_title, $lead->company])->filter()->implode(' at ') ?: 'No company given' }}</span></div>
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-start gap-2">
            <a href="{{ route('leads.focus', $lead->uuid) }}" class="inline-flex h-10 items-center rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90">Reply to this lead</a>
            @if ($canRetry)<form method="post" action="{{ route('leads.retry', $lead) }}" x-data="busyForm" x-on:submit="start" data-busy="Retrying…">@csrf<button type="submit" class="{{ $btn }} h-10">{{ __('Retry CRM sync') }}</button></form>@endif
            @can('act')
            <form method="post" action="{{ route('leads.rescore', $lead) }}">@csrf<button type="submit" class="{{ $btn }} h-10" title="{{ __('Scores this lead again with today\'s rules') }}">{{ __('Re-score') }}</button></form>
            @unless ($lead->status === 'spam')<x-ui.confirm-delete :action="route('leads.spam', $lead)" method="POST" message="{{ __('This lead will be marked as spam and removed from the retry queue. It stays in the CRM if it was already saved there.') }}" label="{{ __('Mark as spam') }}" confirm="{{ __('Yes, mark as spam') }}"/>@endunless
            @endcan
        </div>
    </header>

    <div class="shrink-0 space-y-3 px-5 pb-4 empty:hidden md:px-8">
        @if ($lead->handover_at)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-warn" role="alert">
                <p class="min-w-0 flex-1"><b>{{ __('Needs a person.') }}</b> {{ $lead->handover_reason }}. Flagged {{ $lead->handover_at->diffForHumans() }}. HizFlow does not reply to this on its own.</p>
                @if ($canAct)<form method="post" action="{{ route('leads.handled', $lead) }}">@csrf<button type="submit" class="{{ $btn }} bg-surface">{{ __('Mark as handled') }}</button></form>@endif
            </div>
        @endif
        @if ($lead->status === 'dead')
            <p class="rounded-xl bg-late-soft px-4 py-3 text-[13.5px] text-late" role="alert"><b>{{ __('This lead is not in the CRM.') }}</b> {{ \App\Support\HumanEvent::crmError($lead->last_error) }} Fix the cause, then use <b>{{ __('Retry CRM sync') }}</b>.</p>
        @elseif ($lead->status === 'retrying')
            <p class="rounded-xl bg-warn-soft px-4 py-3 text-[13.5px] text-warn" role="status"><b>{{ __('Waiting to retry.') }}</b> Attempt {{ $lead->sync_attempts }} of {{ config('routewise.crm.max_attempts') }} failed: {{ \App\Support\HumanEvent::crmError($lead->last_error) }} Next attempt {{ $lead->next_retry_at?->diffForHumans() }}.</p>
        @elseif ($lead->status === 'held')
            <p class="rounded-xl bg-surface-3 px-4 py-3 text-[13.5px] text-ink-2" role="note"><b>{{ __('Held.') }}</b> {{ __('This person did not consent to be contacted, so the lead is stored but never routed or sent to the CRM.') }}</p>
        @elseif ($lead->status === 'duplicate' && $lead->duplicateOf)
            <p class="rounded-xl bg-surface-3 px-4 py-3 text-[13.5px] text-ink-2" role="note"><b>{{ __('Duplicate.') }}</b> {{ __('Same person as') }} <a href="{{ route('leads.show', $lead->duplicateOf) }}" class="text-accent hover:underline">{{ $lead->duplicateOf->fullName() }}</a>{{ __('. It was not sent to the CRM again.') }}</p>
        @endif
    </div>

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        {{-- Left: who this is, what they asked, how they scored --}}
        <div class="min-w-0 flex-1">
            <section class="px-5 py-6 md:px-8" aria-label="{{ __('Contact') }}">
                <div class="flex flex-wrap items-baseline justify-between gap-2"><h2 class="{{ $h }}">{{ __('Contact') }}</h2><span class="clock text-[12px] text-ink-3" title="{{ __('Lead ID: quote it in support requests') }}">{{ $lead->uuid }}</span></div>
                <dl class="mt-3 grid gap-x-6 gap-y-2 text-[14px] sm:grid-cols-[110px_1fr]">
                    <dt class="text-ink-3">{{ __('Email') }}</dt><dd class="min-w-0 break-all">{{ $lead->email ?? 'None' }} @if ($lead->is_free_email)<span class="{{ $chip }} ms-1 bg-surface-3 text-ink-2">{{ __('personal email') }}</span>@endif @if ($lead->company_domain)<span class="{{ $chip }} ms-1 bg-ok-soft text-ok">{{ __('company domain') }}</span>@endif</dd>
                    <dt class="text-ink-3">{{ __('Phone') }}</dt><dd><bdi dir="ltr">{{ $lead->phone ?? 'None' }}</bdi> @if ($lead->phone_e164)<span class="clock ms-1 text-[12.5px] text-ink-3">{{ $lead->phone_e164 }}</span>@elseif ($lead->phone)<span class="{{ $chip }} ms-1 bg-warn-soft text-warn">{{ __('could not be read as a phone number') }}</span>@endif</dd>
                    <dt class="text-ink-3">{{ __('Company') }}</dt><dd>{!! $lead->company ? e($lead->company) : $none !!}</dd>
                    <dt class="text-ink-3">{{ __('Job title') }}</dt><dd>{!! $lead->job_title ? e($lead->job_title) : $none !!}</dd>
                    <dt class="text-ink-3">{{ __('Country') }}</dt><dd>{!! $lead->country ? e(\App\Support\Countries::all()[strtoupper($lead->country)] ?? $lead->country) : $none !!}</dd>
                    <dt class="text-ink-3">{{ __('Consent') }}</dt><dd>@if ($lead->consent === true)<span class="{{ $chip }} bg-ok-soft text-ok">{{ __('Given') }}</span>@elseif ($lead->consent === false)<span class="{{ $chip }} bg-late-soft text-late">{{ __('Refused') }}</span>@else<span class="{{ $chip }} bg-surface-3 text-ink-2">{{ __('Not stated') }}</span>@endif</dd>
                    <dt class="text-ink-3">{{ __('Source') }}</dt><dd>{{ $lead->source?->name }} @if ($lead->external_id)<span class="clock ms-1 break-all text-[12.5px] text-ink-3">{{ $lead->external_id }}</span>@endif</dd>
                    @if (! empty($lead->attribution))<dt class="text-ink-3">{{ __('Came from') }}</dt><dd class="min-w-0 break-words">{{ collect(\App\Services\Leads\Attribution::FIELDS)->map(fn ($t, $k) => ! empty($lead->attribution[$k]) ? $t.': '.$lead->attribution[$k] : null)->filter()->implode(' · ') }}</dd>@endif
                    <dt class="text-ink-3">{{ __('Received') }}</dt><dd>{{ app(\App\Support\WorkspaceTime::class)->show($lead->received_at, 'D j M Y, H:i:s') }} <span class="text-ink-3">({{ $lead->received_at->diffForHumans() }})</span></dd>
                </dl>
                @if ($lead->message)
                    <h3 class="{{ $h }} mt-5">{{ __('Message') }}</h3>
                    <p class="mt-1.5 max-w-3xl whitespace-pre-line break-words text-[14px]">{{ $lead->message }}</p>
                @endif
            </section>

            @if ($lead->ai)
                @php($ai = $lead->ai)
                <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Qualification') }}">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div><h2 class="{{ $h }}">{{ __('Qualification') }}</h2><p class="mt-1 text-[12.5px] text-ink-3">{{ $lead->ai_provider }}@unless ($ai['is_ai'] ?? false) · simple keyword check, not AI @endunless</p></div>
                        @can('act')<form method="post" action="{{ route('leads.requalify', $lead) }}" x-data="busyForm" x-on:submit="start" data-busy="Reading…">@csrf<button type="submit" class="{{ $btn }}">{{ __('Read again') }}</button></form>@endcan
                    </div>
                    <p class="mt-3 max-w-3xl text-[14.5px] font-medium">{{ $ai['summary'] }}</p>
                    <dl class="mt-4 grid max-w-3xl grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ([['Intent', \App\Services\Ai\LeadQualifier::INTENT_LABELS[$ai['intent']] ?? ucfirst($ai['intent'])], ['Urgency', ucfirst($ai['urgency'])], ['Budget', ['explicit' => 'Stated', 'implied' => 'Implied', 'none' => 'None'][$ai['budget_signal']] ?? 'Unknown'], ['Timeline', $ai['timeline'] ?? 'Unknown'], ['Team size', $ai['team_size'] ?? 'Unknown'], ['Confidence', (int) round(($ai['confidence'] ?? 0) * 100).'%']] as [$k, $v])
                            <div class="rounded-xl border border-line px-3 py-2"><dt class="text-[12px] text-ink-3">{{ $k }}</dt><dd class="text-[14px] font-medium">{{ $v }}</dd></div>
                        @endforeach
                    </dl>
                    <p class="mt-3 text-[13.5px]"><b>{{ __('Suggested next step:') }}</b> {{ $ai['next_step'] }}</p>
                    @if ($ai['fallback'] ?? false)<p class="mt-2"><span class="{{ $chip }} bg-warn-soft text-warn">{{ __('The AI provider failed, so the keyword reader answered') }}</span></p>@endif
                    @if (in_array($ai['intent'], ['job_seeker', 'support', 'spam'], true))<p class="mt-2"><span class="{{ $chip }} bg-late-soft text-late">{{ __('Probably not a sales lead. Check before spending time.') }}</span></p>@endif
                </section>
            @endif

            @include('leads.partials.follow-ups')

            <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Temperature') }}">
                <h2 class="{{ $h }}">{{ __('Temperature') }} <span class="normal-case tracking-normal">{{ __('· your judgement, kept apart from the score') }}</span></h2>
                <div class="mt-3 flex flex-wrap items-center gap-2 text-[13.5px]"><span class="text-ink-3">{{ __('Calculated') }}</span><x-ui.tier :tier="$lead->tier"/><span class="ms-2 text-ink-3">{{ __('Set by hand') }}</span>@if ($lead->temperature)<x-ui.tier :tier="$lead->temperature"/>@else<span>{{ __('Not set') }}</span>@endif</div>
                @if ($lead->temperature)<p class="mt-2 text-[13px] text-ink-3">Set by {{ $temperatureSetBy ?? 'a former team member' }} on {{ app(\App\Support\WorkspaceTime::class)->show($lead->temperature_set_at, 'j M Y, H:i') }}.@if ($lead->temperature_reason) Reason: {{ $lead->temperature_reason }}@endif</p>@endif
                @can('act')
                    <form method="post" action="{{ route('leads.temperature', $lead) }}" class="mt-3 grid max-w-md gap-2">
                        @csrf
                        <label class="sr-only" for="lt-temp">{{ __('Temperature') }}</label>
                        <select id="lt-temp" name="temperature" class="{{ $in }}"><option value="">{{ __('Not set: show the calculated tier') }}</option>@foreach (['hot', 'warm', 'cold'] as $t)<option value="{{ $t }}" @selected($lead->temperature === $t)>{{ ucfirst($t) }}</option>@endforeach</select>
                        <label class="sr-only" for="lt-reason">{{ __('Reason (optional)') }}</label>
                        <input id="lt-reason" name="reason" class="{{ $in }}" maxlength="200" placeholder="{{ __('Reason (optional, up to 200 characters)') }}">
                        <div><button type="submit" class="{{ $btn }}">{{ __('Save temperature') }}</button></div>
                    </form>
                @endcan
            </section>

            <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Score') }}">
                <h2 class="{{ $h }}">{{ __('Score') }} <span class="normal-case tracking-normal">{{ __('· rule based, every point is listed') }}</span></h2>
                <div class="mt-3 flex flex-wrap items-center gap-3"><span class="clock text-[36px] font-medium leading-none">{{ $lead->score }}</span><span class="text-[13px] text-ink-3">{{ __('of 100') }}</span><x-ui.tier :tier="$lead->tier"/><span class="text-[12.5px] text-ink-3">Hot from {{ config('routewise.tiers.hot') }} points, warm from {{ config('routewise.tiers.warm') }}.</span></div>
                <ul role="list" class="mt-3 max-w-2xl">
                    @forelse ($lead->score_breakdown ?? [] as $line)
                        <li class="flex items-start justify-between gap-3 border-t border-line py-2.5"><span class="min-w-0"><span class="block text-[14px] font-medium">{{ $line['label'] }}</span><span class="block text-[12.5px] text-ink-3">{{ $line['detail'] }}</span></span><span class="clock text-[14px] font-semibold {{ $line['points'] >= 0 ? 'text-ok' : 'text-late' }}">{{ $line['points'] > 0 ? '+' : '' }}{{ $line['points'] }}</span></li>
                    @empty
                        <li class="border-t border-line pt-3 text-[13.5px] text-ink-3">{{ __('No scoring rule matched this lead.') }}</li>
                    @endforelse
                </ul>
            </section>

            <section class="border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Original submission') }}">
                <details>
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-3"><h2 class="{{ $h }}">{{ __('Original submission') }} <span class="normal-case tracking-normal">{{ __('· exactly what the form or sender sent') }}</span></h2><span class="{{ $btn }}">{{ __('Show / hide') }}</span></summary>
                    <div class="mt-3" x-data="copyBtn" data-target="payloadText">
                        <div class="mb-2 flex justify-end"><button type="button" x-on:click="copy" class="{{ $btn }}" aria-label="{{ __('Copy the original submission') }}"><span x-text="label">{{ __('Copy') }}</span></button></div>
                        <pre id="payloadText" class="max-h-96 overflow-auto rounded-xl bg-surface-2 p-4 text-[12.5px] leading-5 text-ink-2" tabindex="0">{{ json_encode($lead->raw_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                    </div>
                </details>
            </section>
        </div>

        {{-- Right: reply clock, owner and CRM, meetings, calls, email, conversation, history --}}
        <div class="w-full shrink-0 border-t border-line lg:w-[440px] lg:border-s lg:border-t-0">
            @if ($lead->sla_status !== 'none')
                @php($due = $lead->first_response_due_at)
                <section class="px-5 py-6 lg:px-6" aria-label="{{ __('Speed to lead') }}">
                    <div class="flex items-center justify-between gap-2"><h2 class="{{ $h }}">{{ __('Speed to lead') }}</h2>@if ($lead->fast_track)<span class="{{ $chip }} bg-warn-soft text-warn">{{ __('Fast track') }}</span>@endif</div>
                    @if ($lead->first_response_at)
                        <p class="mt-3 text-[22px] font-semibold {{ $lead->sla_status === 'met' ? 'text-ok' : 'text-late' }}">{{ \App\Services\Engage\SlaMetrics::human((int) $lead->received_at->diffInSeconds($lead->first_response_at, true)) }}</p>
                        <p class="text-[13px] text-ink-2">to first contact by {{ $lead->first_response_by }} ({{ $lead->first_response_channel }}), {{ $lead->sla_status === 'met' ? 'within the deadline' : 'after the deadline' }}</p>
                    @elseif ($due)
                        <p class="mt-3 text-[22px] font-semibold {{ $due->isPast() ? 'text-late' : 'text-ink' }}">{{ $due->isPast() ? 'Overdue by '.$due->diffForHumans(null, true) : 'Due in '.$due->diffForHumans(null, true) }}</p>
                        <p class="text-[13px] text-ink-2">{{ $lead->owner?->name ?? 'The owner' }} should make first contact by {{ app(\App\Support\WorkspaceTime::class)->show($due, 'j M, H:i') }}.</p>
                    @else
                        <p class="mt-3 text-[22px] font-semibold text-late">{{ __('Missed both deadlines') }}</p>
                        <p class="text-[13px] text-ink-2">{{ __('The manager has been alerted. Contact the lead to close this.') }}</p>
                    @endif
                    @if ($lead->escalation_level >= 1)<p class="mt-2 text-[12.5px] text-ink-3">Escalated {{ $lead->escalated_at?->diffForHumans() }} (level {{ $lead->escalation_level }}).</p>@endif
                    @if ($nextStep)<p class="mt-2 rounded-lg bg-surface-3 px-3 py-2 text-[12.5px] text-ink-2"><b class="font-medium text-ink">{{ __('What happens next.') }}</b> {{ $nextStep }} <a href="{{ route('alerts.edit') }}" class="underline">{{ __('Change this') }}</a></p>@endif
                    @unless ($lead->first_response_at)
                        <form method="post" action="{{ route('leads.contacted', $lead) }}" class="mt-3 grid gap-2 sm:grid-cols-[110px_1fr]">@csrf
                            <label class="sr-only" for="ct-channel">{{ __('How you made contact') }}</label>
                            <select id="ct-channel" name="channel" required class="{{ $in }}"><option value="" selected disabled>{{ __('How did you make contact? *') }}</option><option value="call">{{ __('Call') }}</option><option value="whatsapp">{{ __('WhatsApp') }}</option><option value="email">{{ __('Email') }}</option><option value="meeting">{{ __('Meeting') }}</option></select>
                            <label class="sr-only" for="ct-note">{{ __('Note (optional)') }}</label>
                            <input id="ct-note" name="note" class="{{ $in }}" maxlength="200" placeholder="{{ __('Note (optional)') }}">
                            <div class="sm:col-span-2"><button type="submit" class="{{ $btn }}">{{ __('Mark contacted') }}</button></div>
                        </form>
                    @endunless
                </section>
            @endif

            @if ($lead->sla_status === 'none' && ! $lead->first_response_at && $canAct)
                <section class="px-5 py-6 lg:px-6" aria-label="{{ __('Contacted') }}">
                    <h2 class="{{ $h }}">{{ __('First contact') }}</h2>
                    <p class="mt-1 text-[13px] text-ink-2">{{ $lead->first_name ?: 'This lead' }} has not been contacted yet. If you already did, record it here.</p>
                    <form method="post" action="{{ route('leads.contacted', $lead) }}" class="mt-3 grid gap-2 sm:grid-cols-[170px_1fr]">@csrf
                        <label class="sr-only" for="ct2-channel">{{ __('How you made contact (required)') }}</label>
                        <select id="ct2-channel" name="channel" required class="{{ $in }}"><option value="" selected disabled>{{ __('How? *') }}</option><option value="call">{{ __('Call') }}</option><option value="whatsapp">{{ __('WhatsApp') }}</option><option value="email">{{ __('Email') }}</option><option value="meeting">{{ __('Meeting') }}</option></select>
                        <label class="sr-only" for="ct2-note">{{ __('Note (optional)') }}</label>
                        <input id="ct2-note" name="note" class="{{ $in }}" maxlength="200" placeholder="{{ __('Note (optional)') }}">
                        <div class="sm:col-span-2"><button type="submit" class="{{ $btn }}">{{ __('Mark contacted') }}</button></div>
                    </form>
                </section>
            @endif
            <section class="{{ $lead->sla_status !== 'none' ? 'border-t border-line ' : '' }}px-5 py-6 lg:px-6" aria-label="Owner and CRM">
                <h2 class="{{ $h }}">{{ __('Owner and CRM') }}</h2>
                @if ($canAct && app(\App\Support\RecordVisibility::class)->canReassign())
                    <form method="post" action="{{ route('leads.assign', $lead) }}" class="mt-3 flex gap-2">
                        @csrf
                        <label class="sr-only" for="as-owner">{{ __('Owner') }}</label>
                        <select id="as-owner" name="owner_id" class="{{ $in }}"><option value="">{{ __('Unassigned') }}</option>@foreach ($owners as $o)<option value="{{ $o->id }}" @selected($lead->owner_id === $o->id)>{{ $o->name }}@if ($o->regions) ({{ $o->regions }})@endif</option>@endforeach</select>
                        <button type="submit" class="{{ $btn }} shrink-0">{{ __('Reassign') }}</button>
                    </form>
                @else
                    <p class="mt-3 text-[14px]">{{ $lead->owner?->name ?? 'Unassigned' }}</p>
                @endif
                @if ($whyOwner)<p class="mt-2 text-[12.5px] text-ink-3"><b class="font-medium text-ink-2">{{ __('Why.') }}</b> {{ $whyOwner }} <a href="{{ route('assignment.show') }}" class="underline">{{ __('How leads are assigned') }}</a></p>@endif
                <dl class="mt-4 grid gap-x-4 gap-y-2 text-[13.5px] sm:grid-cols-[90px_1fr]">
                    <dt class="text-ink-3">{{ __('Contact') }}</dt><dd class="min-w-0 break-words">@if ($crmContact)<a href="{{ route('contacts.show', $crmContact) }}" class="text-accent hover:underline">{{ $crmContact->fullName() }}</a> <span class="text-ink-3">{{ __('in your CRM') }}</span>@elseif ($lead->crm_contact_id)<span class="clock break-all">{{ $lead->crm_contact_id }}</span>@else<span class="text-ink-3">{{ __('Not created') }}</span>@endif</dd>
                    <dt class="text-ink-3">{{ __('Deal') }}</dt><dd class="min-w-0 break-words">@if ($crmDeal)<a href="{{ route('deals.show', $crmDeal) }}" class="text-accent hover:underline">{{ $crmDeal->name }}</a> <span class="text-ink-3">({{ $crmDeal->stage->name ?? '' }})</span>@elseif ($lead->crm_deal_id)<span class="clock break-all">{{ $lead->crm_deal_id }}</span>@else<span class="text-ink-3">{{ __('Not created') }}</span>@endif</dd>
                    <dt class="text-ink-3">{{ __('Save attempts') }}</dt><dd>{{ $lead->sync_attempts }} of {{ config('routewise.crm.max_attempts') }}</dd>
                    @if ($lead->synced_at)<dt class="text-ink-3">{{ __('Saved') }}</dt><dd>{{ app(\App\Support\WorkspaceTime::class)->show($lead->synced_at, 'j M, H:i:s') }}</dd>@endif
                </dl>
            </section>

            @unless (in_array($lead->status, ['spam', 'duplicate'], true))
                @include('leads.partials.meetings')
                @include('leads.partials.calls')
                @include('leads.partials.email')

                @php($waMessages = $lead->messages->where('channel', 'whatsapp'))
                <section class="border-t border-line px-5 py-6 lg:px-6" id="conversation" aria-label="{{ __('Conversation') }}">
                    <h2 class="{{ $h }}">{{ __('Conversation') }} <span class="normal-case tracking-normal">· {{ $channel->name() }}@if ($channel->isSimulated()), nothing is actually sent @endif</span></h2>
                    @if ($waMessages->isEmpty())
                        <p class="mt-3 text-[13.5px] text-ink-3">{{ __('No messages yet.') }}</p>
                    @else
                        <ul class="mt-3 grid gap-2" role="list">
                            @foreach ($waMessages as $m)
                                <li class="max-w-[88%] rounded-2xl px-3.5 py-2 text-[13.5px] {{ $m->direction === 'in' ? 'me-auto bg-surface-3' : 'ms-auto bg-accent-soft' }}"><span class="whitespace-pre-line break-words">{{ $m->body }}</span><span class="mt-0.5 block text-[11.5px] text-ink-3">{{ $m->sender }} · {{ app(\App\Support\WorkspaceTime::class)->show($m->created_at, 'j M, H:i') }} · {{ $m->status === 'recorded' ? 'simulated' : $m->status }}@if ($m->error) · {{ $m->error }}@endif</span></li>
                            @endforeach
                        </ul>
                        @if ($messagesTotal > $lead->messages->count())<p class="mt-2 text-[12.5px] text-ink-3">Showing the newest {{ $lead->messages->count() }} of {{ number_format($messagesTotal) }} messages (all channels). <a href="{{ request()->fullUrlWithQuery(['history' => min(400, $historySize + 40)]) }}" class="font-medium text-accent hover:underline">Show 40 more</a></p>@endif
                    @endif
                    @if ($canMessage)
                        @php($waDraft = session('draft.channel') === 'whatsapp' ? session('draft') : null)
                        @if ($waDraft)<div class="mt-3">@include('leads.partials.draft-notice', ['draft' => $waDraft])</div>@endif
                        <form method="post" action="{{ route('leads.message', $lead) }}" class="mt-3 flex gap-2" x-data="busyForm" @submit="start" data-busy="Sending…">@csrf<input type="hidden" name="_f" value="wa">@if (($waDraft["kind"] ?? null) === "review" || (old("_f") === "wa" && old("review_request")))<input type="hidden" name="review_request" value="1">@endif
                            <label class="sr-only" for="wa-body">{{ __('Message (required)') }}</label>
                            <input id="wa-body" name="body" class="{{ $in }} h-10" maxlength="1000" required value="{{ old('_f') === 'wa' ? old('body') : ($waDraft['body'] ?? '') }}" placeholder="Write to {{ $lead->first_name ?: 'the lead' }}. Sending counts as first contact.">
                            <button type="submit" class="h-10 shrink-0 rounded-xl border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Send') }}</button>
                        </form>
                        @if ($canAct)
                            <form method="post" action="{{ route('leads.draft', $lead) }}" class="mt-2 flex flex-wrap items-center gap-2">@csrf<input type="hidden" name="channel" value="whatsapp"><button type="submit" class="{{ $btn }}">{{ __('Suggest a draft') }}</button><span class="text-[12.5px] text-ink-3">{{ __('Nothing is sent until you press Send.') }}</span></form>
                            @include('leads.partials.saved-reply-picker', ['channel' => 'whatsapp'])
                        @endif
                        @if ($channel->isSimulated() && (config('routewise.public_demo') || app()->isLocal()))
                            <form method="post" action="{{ route('leads.simulate-reply', $lead) }}" class="mt-3 flex gap-2">@csrf
                                <label class="sr-only" for="wa-sim">{{ __('Simulated customer reply (required)') }}</label>
                                <input id="wa-sim" name="body" class="{{ $in }}" maxlength="1000" required placeholder="{{ __('Demo: reply as the customer, e.g. We are 25 people and want to start next month') }}">
                                <button type="submit" class="{{ $btn }} shrink-0">{{ __('Simulate reply') }}</button>
                            </form>
                        @endif
                    @else
                        <p class="mt-3 text-[13px] text-ink-3">{{ __('This lead cannot be messaged: it needs consent and a valid phone number.') }}</p>
                    @endif
                </section>
            @endunless

            <section class="border-t border-line px-5 py-6 lg:px-6" aria-label="{{ __('Timeline') }}">
                <h2 class="{{ $h }}">{{ __('Timeline') }} <span class="normal-case tracking-normal">{{ __('· oldest first') }}</span></h2>
                @if ($eventsTotal > $lead->events->count())<p class="mt-1 text-[12.5px] text-ink-3">Showing the newest {{ $lead->events->count() }} of {{ number_format($eventsTotal) }} events. <a href="{{ request()->fullUrlWithQuery(['history' => min(400, $historySize + 40)]) }}" class="font-medium text-accent hover:underline">Show 40 more</a></p>@endif
                <ul class="mt-3 grid gap-2" role="list">
                    @foreach ($lead->events as $event)
                        <li class="grid grid-cols-[96px_1fr] gap-3 text-[13px]"><span class="clock text-ink-3">{{ app(\App\Support\WorkspaceTime::class)->show($event->created_at, 'j M, H:i:s') }}</span><span class="min-w-0 break-words">{{ $event->message }}</span></li>
                    @endforeach
                </ul>
            </section>

            <section class="border-t border-line px-5 py-6 lg:px-6" aria-label="{{ __('CRM save attempts') }}">
                <h2 class="{{ $h }}">{{ __('Saving to the CRM') }}</h2>
                @if ($lead->attempts->isEmpty())
                    <p class="mt-3 text-[13.5px] text-ink-3">{{ __('HizFlow has not tried to save this lead to the CRM yet.') }}</p>
                @else
                    <ul class="mt-3" role="list">
                        @foreach ($lead->attempts as $a)
                            <li class="flex items-start gap-3 border-t border-line py-2.5 text-[13px] first:border-0"><span class="clock w-6 shrink-0 text-ink-3" title="{{ __('Attempt number') }}">#{{ $a->attempt }}</span><span class="min-w-0 flex-1"><span class="{{ $chip }} {{ $a->outcome === 'success' ? 'bg-ok-soft text-ok' : ($a->outcome === 'retry' ? 'bg-warn-soft text-warn' : 'bg-late-soft text-late') }}">{{ ucfirst(str_replace('_', ' ', $a->outcome)) }}</span>@if ($a->error)<span class="mt-1 block break-words text-ink-3">{{ $a->error }}</span>@endif</span><span class="clock shrink-0 text-ink-3" title="{{ __('HTTP answer code and how long the call took') }}">{{ $a->http_status ?? 'No answer' }} · {{ number_format($a->duration_ms) }} ms</span></li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
