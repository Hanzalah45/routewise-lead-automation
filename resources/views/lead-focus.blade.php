@extends('layouts.shell')
@section('title', $lead->fullName())

@php
    $initials = strtoupper(mb_substr($lead->first_name ?: $lead->email, 0, 1).mb_substr($lead->last_name ?? '', 0, 1));
    $hue = crc32($lead->fullName()) % 6;
    $ic = [
        'phone' => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z',
        'mail' => 'M4 6h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1ZM3 7l9 6 9-6',
        'building' => 'M4 21V5a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v16M14 9h5a1 1 0 0 1 1 1v11M3 21h18M8 8h2M8 12h2M8 16h2',
        'pin' => 'M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11ZM12 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
        'inbound' => 'M4 12h12m-5-5 5 5-5 5',
        'clock' => 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM5 20a7 7 0 0 1 14 0',
        'check' => 'm5 12 5 5 9-10',
        'alert' => 'M12 8v5M12 17h.01M10.3 4.5 2.8 17.5A2 2 0 0 0 4.5 20.5h15a2 2 0 0 0 1.7-3L13.7 4.5a2 2 0 0 0-3.4 0Z',
        'chat' => 'M21 12a8 8 0 0 1-11.5 7.2L4 20l1-4.5A8 8 0 1 1 21 12Z',
        'chev' => 'm9 6 6 6-6 6',
    ];
    $tierClass = ['hot' => 'bg-ok-soft text-ok', 'warm' => 'bg-warn-soft text-warn', 'cold' => 'bg-surface-3 text-ink-2'][$lead->tier] ?? 'bg-surface-3 text-ink-2';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    {{-- Where you are --}}
    <div class="flex h-[52px] shrink-0 items-center gap-2 px-5 text-[13px] md:px-8">
        <a href="{{ route('today') }}" class="text-ink-3 transition hover:text-ink">{{ __('Today') }}</a>
        <svg viewBox="0 0 24 24" class="size-3.5 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic['chev'] }}"/></svg>
        <span class="truncate font-medium">{{ $lead->fullName() }}</span>
        <a href="{{ route('leads.show', $lead->uuid) }}" class="ms-auto shrink-0 text-ink-3 transition hover:text-ink">Meetings, follow-ups and CRM</a>
    </div>

    {{-- Header: the person, the one sentence, the clock, the one action --}}
    <header class="flex flex-col gap-6 border-t border-line px-5 pt-7 pb-6 md:px-8 xl:flex-row xl:flex-wrap xl:items-start xl:justify-between xl:gap-x-10">
        <div class="flex w-full min-w-0 gap-5 xl:max-w-2xl xl:flex-1">
            <span class="av av-{{ $hue }} hidden size-[64px] shrink-0 place-items-center rounded-full text-[20px] font-semibold sm:grid">{{ $initials }}</span>
            <div class="min-w-0">
                <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em] md:text-[32px] md:leading-[38px]">{{ $lead->fullName() }}</h1>
                <p class="mt-1 text-[14px] text-ink-3">{{ collect([$lead->job_title, $lead->company])->filter()->implode(' · ') ?: 'No role or company on file' }}</p>
                <p class="mt-3 text-[15px] leading-relaxed text-ink">{{ $line }}</p>
                <div class="mt-4 flex flex-wrap items-center gap-2 text-[12.5px]">
                    <span class="rounded-full border border-line px-2.5 py-1 text-ink-2">{{ ucfirst((string) $lead->tier) }} · score {{ $lead->score }}</span>
                    <span class="rounded-full border border-line px-2.5 py-1 text-ink-2">{{ $lead->source?->name ?? 'Direct' }}</span>
                    <span class="rounded-full border border-line px-2.5 py-1 text-ink-2">{{ $lead->owner?->name ?? 'Unassigned' }}</span>
                    @if ($lead->isClosed())<span class="rounded-full bg-surface-3 px-2.5 py-1 font-medium text-ink-2">Closed · {{ \App\Models\Lead::closeLabel($lead->closed_reason) }}</span>@endif
                    @if ($localTime)<span class="rounded-full border border-line px-2.5 py-1 text-ink-2">{{ $localTime }} there · estimated</span>@endif
                </div>
            </div>
        </div>

        <div class="flex w-full flex-col items-start gap-4 xl:w-auto xl:items-end">
            @if ($waiting)
                <div x-data="focusClock" data-due="{{ $dueMs }}" class="xl:text-end">
                    <div :class="captionClass" x-text="caption"></div>
                    <div :class="clockClass" x-text="label"></div>
                </div>
            @endif
            <div class="flex w-full flex-wrap items-center gap-x-5 gap-y-3 xl:w-auto">
                @if ($lead->isClosed())@if (! $lead->erased_at)@can('act')<form method="post" action="{{ route('leads.reopen', $lead->uuid) }}" class="flex-1 sm:flex-none">@csrf<button type="submit" class="inline-flex h-12 w-full items-center justify-center rounded-xl bg-accent px-6 text-[15px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Reopen this lead') }}</button></form>@endcan @endif @else
                <a href="{{ $href }}" class="inline-flex h-12 flex-1 items-center justify-center gap-2 sm:flex-none rounded-xl bg-accent px-6 text-[15px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">
                    <svg viewBox="0 0 24 24" class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $action === 'Call' ? $ic['phone'] : $ic['mail'] }}"/></svg>
                    {{ $action }} now
                </a>
                @endif
                @if ($action === 'Call' && $lead->email)<a href="mailto:{{ $lead->email }}" class="text-[14px] font-medium text-ink-2 transition hover:text-accent">Email</a>@endif
                @if ($waLink)<a href="{{ $waLink }}" target="_blank" rel="noopener" class="text-[14px] font-medium text-ink-2 transition hover:text-accent">{{ __('WhatsApp') }}</a>@endif
                @can('act') @if ($waiting) <a href="#record-contact" x-data="openTarget" data-target="record-contact" @click.prevent="go" class="text-[14px] font-medium text-accent transition hover:underline lg:hidden">{{ __('Already contacted? Record it') }}</a> @endif @endcan
            </div>
        </div>
    </header>

    {{-- Activity first, the facts beside it --}}
    <div class="flex min-h-0 flex-1 flex-col border-t border-line lg:flex-row">
        <section class="min-w-0 flex-1 px-5 py-6 md:px-8" aria-label="{{ __('Activity') }}">
            @if (filled($lead->message))
                <figure class="mb-5 max-w-2xl rounded-2xl bg-surface-2 px-4 py-3.5" aria-label="What {{ $lead->first_name ?: 'the customer' }} wrote">
                    <figcaption class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">What {{ $lead->first_name ?: 'the customer' }} wrote</figcaption>
                    <blockquote class="mt-1.5 whitespace-pre-line break-words text-[14.5px] leading-relaxed text-ink">{{ $lead->message }}</blockquote>
                </figure>
            @endif
            @can('act')
            <form method="post" action="{{ route('leads.note', $lead->uuid) }}" class="max-w-2xl rounded-2xl border border-line bg-surface p-3 focus-within:border-accent">
                @csrf
                <label for="note-body" class="sr-only">{{ __('Write a note') }}</label>
                <textarea id="note-body" name="body" rows="2" maxlength="1000" required aria-label="{{ __('Note about this lead (required)') }}" placeholder="Write a note about this lead… (type @ and a teammate's name to tell them)" class="w-full resize-none bg-transparent px-1 py-1 text-[14.5px] outline-none placeholder:text-ink-3">{{ old('body') }}</textarea>
                @error('body')<p class="px-1 text-[12.5px] text-late">{{ $message }}</p>@enderror
                @php
                    $people = \App\Services\Leads\Mentions::people(auth()->user());
                @endphp
                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    @if ($people->isNotEmpty())
                        <div class="flex min-w-0 items-center gap-2">
                            <label for="note-mention" class="shrink-0 text-[12.5px] text-ink-3">{{ __('Tell') }}</label>
                            <select id="note-mention" name="mention" class="h-9 min-w-0 max-w-[200px] rounded-lg border border-line bg-surface px-2.5 text-[13px] text-ink-2" aria-describedby="note-mention-hint">
                                <option value="">{{ __('Nobody (just save)') }}</option>
                                @foreach ($people as $p)<option value="{{ $p->id }}" @selected((string) old('mention') === (string) $p->id)>{{ $p->name }}</option>@endforeach
                            </select>
                        </div>
                        <span id="note-mention-hint" class="sr-only">{{ __('The person you choose gets an email with your note and a link to this lead, if they are allowed to open it.') }}</span>
                    @else
                        <span></span>
                    @endif
                    <button type="submit" class="h-9 rounded-lg border border-line-strong px-4 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Save note') }}</button>
                </div>
            </form>
            @endcan
            <h2 class="mt-8 text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Activity') }}</h2>
            @if ($feed->isEmpty())
                <p class="mt-4 text-[14px] text-ink-3">{{ __('Nothing has happened yet. The first call or message will appear here.') }}</p>
            @else
            <ol class="mt-5 grid max-w-2xl gap-6">
                @foreach ($feed as $item)
                    @php
                        $tone = ['alert' => ['bg-late-soft', 'text-late', 'alert'], 'in' => ['bg-accent-soft', 'text-accent', 'chat'], 'out' => ['bg-ok-soft', 'text-ok', 'chat'], 'note' => ['bg-warn-soft', 'text-warn', 'chat'], 'event' => ['bg-surface-3', 'text-ink-3', 'inbound']][$item['kind']];
                    @endphp
                    <li class="rise flex gap-4" style="--i: {{ min($loop->index, 8) }}">
                        <span class="grid size-8 shrink-0 place-items-center rounded-full {{ $tone[0] }} {{ $tone[1] }}">
                            <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic[$tone[2]] }}"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[14.5px] leading-relaxed {{ $item['kind'] === 'alert' ? 'font-medium text-ink' : 'text-ink-2' }}">{{ \Illuminate\Support\Str::limit($item['text'], 320) }}</p>
                            <p class="mt-0.5 text-[12.5px] text-ink-3">{{ isset($item['meta']) ? $item['meta'].' · ' : '' }}{{ $item['at']->diffForHumans() }}</p>
                        </div>
                    </li>
                @endforeach
            </ol>
            @if ($feedTotal > $feed->count())
                <p class="mt-6 max-w-2xl text-[13px] text-ink-3">Showing the latest {{ $feed->count() }} of {{ number_format($feedTotal) }} activities.
                    <a href="{{ request()->fullUrlWithQuery(['feed' => min(300, $feedSize + 30)]) }}" class="ms-1 font-medium text-accent hover:underline">Show 30 older</a></p>
            @endif
            @endif
        </section>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[340px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('About this lead') }}">
            @include('leads.partials.erased-notice')
            @include('leads.partials.write-here')
            @include('leads.partials.duplicates')
            @include('leads.partials.merge-another')
            @include('leads.partials.do-not-contact')
            @include('leads.partials.review')
            @include('leads.partials.rebook')
            @include('leads.partials.tags')
            @include('leads.partials.attachments')
            @include('leads.partials.details')
            @if ($lead->isClosed())
            <div class="mb-8 rounded-2xl bg-surface-2 px-4 py-3.5" role="status">
                <p class="text-[14px] font-medium">Closed: {{ \App\Models\Lead::closeLabel($lead->closed_reason) }}</p>
                <p class="mt-0.5 text-[12.5px] text-ink-3">{{ $lead->closed_by ? 'By '.$lead->closed_by.', ' : '' }}{{ $lead->closed_at->diffForHumans() }}. Its reminders are cancelled and it is out of the waiting lists.</p>
                @if (! $lead->erased_at)@can('act')<form method="post" action="{{ route('leads.reopen', $lead->uuid) }}" class="mt-3">@csrf<button type="submit" class="inline-flex h-10 items-center rounded-lg border border-line-strong px-4 text-[13.5px] font-medium transition hover:bg-surface-3">{{ __('Reopen this lead') }}</button></form>@endcan @endif
            </div>
            @endif
            @can('act')
            @if ($waiting)
            <details id="record-contact" class="mb-8 rounded-2xl border border-line bg-surface">
                <summary class="flex h-11 cursor-pointer list-none items-center px-4 text-[14px] font-medium">{{ __('I already contacted them') }}</summary>
                <form method="post" action="{{ route('leads.contacted', $lead->uuid) }}" class="grid gap-3 border-t border-line p-4">
                    @csrf
                    <label class="text-[13px] text-ink-2" for="contact-channel">{{ __('How') }}</label>
                    <select id="contact-channel" name="channel" required class="h-10 rounded-lg border border-line bg-surface px-3 text-[14px]"><option value="" selected disabled>{{ __('How? *') }}</option><option value="call">{{ __('Call') }}</option><option value="whatsapp">{{ __('WhatsApp') }}</option><option value="email">{{ __('Email') }}</option><option value="meeting">{{ __('Meeting') }}</option></select>
                    <input name="note" maxlength="200" placeholder="{{ __('Optional note') }}" aria-label="{{ __('Note') }}" class="h-10 rounded-lg border border-line bg-surface px-3 text-[14px] outline-none placeholder:text-ink-3 focus:border-accent">
                    <button type="submit" class="h-10 rounded-lg border border-line-strong text-[14px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Mark as contacted') }}</button>
                </form>
            </details>
            @endif

            <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Next steps') }}</h2>
            @if ($followUps->isNotEmpty())
            <ul class="mt-3 grid gap-2.5 text-[13.5px]">
                @foreach ($followUps as $f)
                    <li class="flex items-start gap-3">
                        <form method="post" action="{{ route('followups.complete', $f->uuid) }}">@csrf<button type="submit" class="mt-0.5 grid size-5 place-items-center rounded-full border border-line-strong text-transparent transition hover:border-ok hover:text-ok" aria-label="{{ __('Mark done') }}"><svg viewBox="0 0 24 24" class="size-3" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic['check'] }}"/></svg></button></form>
                        <div class="min-w-0 flex-1">
                            <div class="{{ $f->due_at->isPast() ? 'text-late' : 'text-ink' }}">{{ \App\Models\FollowUp::KINDS[$f->kind] ?? ucfirst($f->kind) }} · {{ $f->due_at->copy()->setTimezone($timeZone)->format('j M, H:i') }}</div>
                            @if ($f->note)<div class="truncate text-[12.5px] text-ink-3">{{ $f->note }}</div>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            @elseif ($lead->isClosed())
            <p class="mt-3 text-[13.5px] text-ink-3">{{ __('Nothing planned: this lead is closed.') }}</p>
            @elseif ($lead->first_response_at !== null)
            <p class="mt-3 rounded-xl bg-warn-soft px-3.5 py-2.5 text-[13.5px] text-warn" role="status"><b class="font-medium">{{ __('No next step is planned.') }}</b> Someone made first contact {{ $lead->first_response_at->diffForHumans() }}. Plan a follow-up below, or close the lead if it is finished.</p>
            @else
            <p class="mt-3 text-[13.5px] text-ink-3">{{ __('Nothing planned yet.') }}</p>
            @endif
            <form method="post" action="{{ route('leads.followups.store', $lead->uuid) }}" class="mt-4 grid gap-2.5">
                @csrf
                <div class="grid gap-2.5">
                    <label class="text-[12.5px] font-medium text-ink-2" for="fk-kind">{{ __('What to do') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                    <select id="fk-kind" name="kind" required class="h-10 rounded-lg border border-line bg-surface px-3 text-[14px]"><option value="" selected disabled>{{ __('Choose…') }}</option>@foreach (\App\Models\FollowUp::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    <label class="text-[12.5px] font-medium text-ink-2" for="fk-due">When ({{ $timeZone }}) <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                    <input id="fk-due" type="datetime-local" name="due_at" required value="{{ old('due_at', now()->setTimezone($timeZone)->addDay()->setTime(9, 0)->format('Y-m-d\TH:i')) }}" class="h-10 min-w-0 rounded-lg border border-line bg-surface px-2 text-[13.5px]">
                </div>
                @error('due_at')<p class="text-[12.5px] text-late">{{ $message }}</p>@enderror
                <label class="text-[12.5px] font-medium text-ink-2" for="fk-note">{{ __('Note (optional)') }}</label>
                <input id="fk-note" name="note" maxlength="300" placeholder="{{ __('Up to 300 characters') }}" class="h-10 rounded-lg border border-line bg-surface px-3 text-[14px] outline-none placeholder:text-ink-3 focus:border-accent">
                <button type="submit" class="h-10 rounded-lg border border-line-strong text-[14px] font-medium transition hover:bg-surface-2">{{ __('Add follow-up') }}</button>
                <p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p>
            </form>
            @endcan

            @can('act')
            @unless ($lead->isClosed())
            @if (! $hasChase)
            <form method="post" action="{{ route('leads.chase', $lead->uuid) }}" class="mt-6 grid gap-2.5 rounded-2xl border border-line p-3.5" aria-label="Plan a chase">
                @csrf
                <p class="text-[13.5px] font-medium">{{ __('Chase them if they go quiet') }}</p>
                <p class="text-[12.5px] text-ink-3">{{ __('Plans reminders for you. HizFlow sends nothing. If the customer replies, the rest of the chase is cancelled by itself.') }}</p>
                <label class="text-[12.5px] font-medium text-ink-2" for="ch-preset">{{ __('When') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                <select id="ch-preset" name="preset" required class="h-10 rounded-lg border border-line bg-surface px-3 text-[14px]"><option value="" selected disabled>{{ __('Choose…') }}</option>@foreach (\App\Actions\FollowUps\PlanChase::PRESETS as $k => $p)<option value="{{ $k }}">{{ $p['label'] }}</option>@endforeach</select>
                <label class="text-[12.5px] font-medium text-ink-2" for="ch-kind">{{ __('How') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                <select id="ch-kind" name="kind" required class="h-10 rounded-lg border border-line bg-surface px-3 text-[14px]"><option value="" selected disabled>{{ __('Choose…') }}</option>@foreach (\App\Actions\FollowUps\PlanChase::KINDS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                <button type="submit" class="h-10 rounded-lg border border-line-strong text-[14px] font-medium transition hover:bg-surface-2">{{ __('Plan the chase') }}</button>
            </form>
            @endif

            <details id="close-lead" class="mt-4 rounded-2xl border border-line bg-surface">
                <summary class="flex h-11 cursor-pointer list-none items-center px-4 text-[14px] font-medium">{{ __('Close this lead') }}</summary>
                <form method="post" action="{{ route('leads.close', $lead->uuid) }}" class="grid gap-2.5 border-t border-line p-4">
                    @csrf
                    <p class="text-[12.5px] text-ink-3">{{ __('A closed lead stops its reminders and leaves the "no next step" lists. You can reopen it later.') }}</p>
                    <label class="text-[12.5px] font-medium text-ink-2" for="cl-reason">{{ __('Why?') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                    <select id="cl-reason" name="reason" required class="h-10 rounded-lg border border-line bg-surface px-3 text-[14px]"><option value="" selected disabled>{{ __('Choose…') }}</option>@foreach (\App\Models\Lead::CLOSE_REASONS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select>
                    <label class="text-[12.5px] font-medium text-ink-2" for="cl-note">{{ __('Note (optional)') }}</label>
                    <input id="cl-note" name="note" maxlength="300" class="h-10 rounded-lg border border-line bg-surface px-3 text-[14px]">
                    <button type="submit" class="h-10 rounded-lg border border-line-strong text-[14px] font-medium transition hover:bg-surface-2">{{ __('Close the lead') }}</button>
                </form>
            </details>
            @endunless
            @endcan

            <h2 class="mt-8 text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('About') }}</h2>
            <dl class="mt-4 grid gap-4 text-[13.5px]">
                @foreach ([['phone', 'Phone', $lead->phone, true], ['mail', 'Email', $lead->email, false], ['building', 'Company', $lead->company, false], ['pin', 'Country', $lead->country ? \App\Support\Countries::all()[strtoupper($lead->country)] ?? $lead->country : null, false], ['clock', 'Received', app(\App\Support\WorkspaceTime::class)->show($lead->received_at, 'j M Y, H:i'), false], ['user', 'Owner', $lead->owner?->name, false]] as [$icon, $label, $value, $mono])
                    <div class="flex items-start gap-3">
                        <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic[$icon] }}"/></svg>
                        <div class="min-w-0 flex-1">
                            <dt class="text-[12px] text-ink-3">{{ $label }}</dt>
                            <dd class="truncate {{ $mono ? 'clock' : ($icon === 'mail' ? 'ltr-iso' : '') }} {{ $value ? '' : 'text-ink-3' }}">{{ $value ?: 'Not on file' }}</dd>
                        </div>
                    </div>
                @endforeach
            </dl>

            @if (! empty($lead->attribution))
            <h2 class="mt-8 text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Where it came from') }}</h2>
            <dl class="mt-3 grid gap-2.5 text-[13px]">
                @foreach (\App\Services\Leads\Attribution::FIELDS as $key => $text)
                    @if (! empty($lead->attribution[$key]))
                        <div><dt class="text-[12px] text-ink-3">{{ $text }}</dt><dd class="break-words">{{ $lead->attribution[$key] }}</dd></div>
                    @endif
                @endforeach
            </dl>
            @endif

            @if ($reasons->isNotEmpty())
            <h2 class="mt-8 text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">Why {{ $lead->score }}</h2>
            <ul class="mt-3 grid gap-2.5 text-[13px] text-ink-2">
                @foreach ($reasons as $r)
                    <li class="flex items-start gap-2.5"><svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0 text-ok" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic['check'] }}"/></svg><span>{{ $r['label'] }}</span></li>
                @endforeach
            </ul>
            @endif
        </aside>
    </div>
</div>
@endsection
