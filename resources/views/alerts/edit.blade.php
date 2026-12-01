@extends('layouts.shell')
@section('title', __('Alerts'))

@php
    $admin = auth()->user()->isAdmin();
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $box = 'flex cursor-pointer items-start gap-2.5 py-3 text-[14px] md:py-1';   // tall enough to tap on a phone
    $row = 'flex cursor-pointer items-start gap-2.5 rounded-lg px-2 py-3 text-[14px] hover:bg-surface-2 md:py-1.5';
    $ring = 'focus-visible:ring-2 focus-visible:ring-accent/30';
    $chk = 'mt-0.5 size-4 shrink-0 accent-[var(--accent)]';
    $old = session()->hasOldInput();
    $slackLabels = ['arrived' => ['off' => 'Do not post to Slack', 'hot' => 'Post hot leads only', 'all' => 'Post every new lead'], 'other' => ['off' => 'Do not post to Slack', 'all' => 'Post to Slack']];
    $assigneeLabel = 'the person who has the lead';   // the same words at every step: who that is changes, the label does not
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col md:overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Alerts') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('Choose who is told, and where, when a lead arrives and when nobody answers it.') }}</p>
    </header>
    @unless ($admin)<p class="mx-5 mb-3 rounded-xl bg-surface-3 px-4 py-2.5 text-[13px] text-ink-2 md:mx-8" role="note">{{ __('Read-only. Only admins can change the alerts.') }}</p>@endunless
    @if (! $emailOn || ! $slackOn)
        <div class="mx-5 mb-3 grid gap-1 rounded-xl bg-warn-soft px-4 py-2.5 text-[13px] text-warn md:mx-8" role="note">
            <p class="font-medium">{{ __('Not sending yet. Your choices are saved, but:') }}</p>
            @unless ($emailOn)<p>Email sending is not set up, so email alerts are only recorded in the <a href="{{ route('outbox.index') }}" class="underline">{{ __('Outbox') }}</a>.</p>@endunless
            @unless ($slackOn)<p>{{ __('Slack is not connected, so Slack posts are skipped.') }}</p>@endunless
            <p>{{ __('Set them up under') }} <a href="{{ route('integrations.index') }}" class="underline">{{ __('Integrations') }}</a>.</p>
        </div>
    @endif
    @if ($problems !== [])
        <div class="mx-5 mb-3 rounded-xl bg-late-soft px-4 py-2.5 text-[13px] text-late md:mx-8" role="alert">
            <p class="font-medium">{{ __('Check this before relying on these alerts:') }}</p>
            <ul class="mt-1 grid list-disc gap-1 ps-5">@foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        </div>
    @endif
    <p class="mx-5 mb-3 text-[12.5px] text-ink-3 md:mx-8">{{ __('Alerts of the last 24 hours:') }}
        <b class="font-medium text-ink-2">{{ $recent['sent'] }} sent</b>, {{ $recent['pending'] }} {{ $emailOn ? 'waiting' : 'saved, not sent' }}, {{ $recent['skipped'] }} skipped, <span @class(['text-late font-medium' => $recent['failed'] > 0])>{{ $recent['failed'] }} failed</span>.
        <a href="{{ route('outbox.index') }}" class="underline">{{ __('See each one in the Outbox') }}</a>.</p>

    <section class="mx-5 mb-4 rounded-2xl border border-line bg-surface-2 p-4 md:mx-8" aria-labelledby="alerts-overview">
        <h2 id="alerts-overview" class="{{ $h }}">{{ $emailOn && $slackOn ? 'What happens now' : 'Saved settings' }}</h2>
        <ol class="mt-3 grid gap-2.5 text-[13.5px] text-ink-2">
            @foreach ($events as $key => $title)
                <li class="flex gap-3"><span class="mt-px grid size-5 shrink-0 place-items-center rounded-full bg-accent-soft text-[11.5px] font-semibold text-accent" aria-hidden="true">{{ $loop->iteration }}</span><span class="min-w-0"><b class="font-medium text-ink">{{ $title }}.</b> {{ $summaries[$key] }}@if ($key === 'missed_second') After this the timer stops and the lead stays where it is.@endif</span></li>
            @endforeach
        </ol>
    </section>

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <form method="post" action="{{ route('alerts.update') }}" novalidate class="min-w-0 flex-1" x-data="dirtyForm" @change="mark" @input="mark">
            @csrf @method('PUT')
            <fieldset @disabled(! $admin) class="m-0 min-w-0 border-0 p-0">
                @foreach ($events as $key => $title)
                    @php($p = $plans[$key])
                    <section class="@if (! $loop->first) border-t border-line @endif px-5 py-6 md:px-8" aria-labelledby="alert-{{ $key }}">
                        <h2 id="alert-{{ $key }}" class="flex items-center gap-2.5 text-[15.5px] font-semibold"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-accent text-[12px] font-semibold text-accent-ink" aria-hidden="true">{{ $loop->iteration }}</span><span><span class="sr-only">Step {{ $loop->iteration }}: </span>{{ $title }}</span></h2>

                        <div class="mt-3 grid max-w-3xl gap-0.5 md:mt-4 md:gap-2">
                            <label class="{{ $box }}"><input type="checkbox" name="{{ $key }}[assignee]" value="1" class="{{ $chk }}" @checked($old ? old("{$key}.assignee") : $p['assignee'])><span>Email {{ $assigneeLabel }}@if ($key === 'missed_first')<span class="block text-[12.5px] text-ink-3">{{ __('After the lead moves, that is the new owner.') }}</span>@endif</span></label>
                            @if ($key === 'missed_first')
                                <label class="{{ $box }}"><input type="checkbox" name="{{ $key }}[previous]" value="1" class="{{ $chk }}" @checked($old ? old("{$key}.previous") : $p['previous'])><span>{{ __('Email the person who had it before') }}<span class="block text-[12.5px] text-ink-3">{{ __('Only when “Move the lead to the next best owner” (below) is on and someone else takes the lead.') }}</span></span></label>
                            @endif
                            <label class="{{ $box }}"><input type="checkbox" name="{{ $key }}[manager]" value="1" class="{{ $chk }}" @checked($old ? old("{$key}.manager") : $p['manager'])><span>{{ __('Email the manager address') }}<span class="block text-[12.5px] text-ink-3">@if ($admin){{ $manager ?: 'No address set' }}. @endif Change it on the <a href="{{ route('engage.settings') }}" class="underline">{{ __('Response time') }}</a> page.</span></span></label>
                        </div>

                        @php($pickedUsers = $old ? array_map('intval', (array) old("{$key}.users", [])) : $p['users'])
                        @php($pickedOwners = $old ? array_map('intval', (array) old("{$key}.owners", [])) : $p['owners'])
                        @php($pickedNames = $members->whereIn('id', $pickedUsers)->pluck('name')->merge($handlers->whereIn('id', $pickedOwners)->pluck('name'))->values()->all())
                        @php($pickedLabel = count($pickedNames) === 0 ? 'Choose people' : (count($pickedNames) <= 2 ? implode(', ', $pickedNames) : $pickedNames[0].' and '.(count($pickedNames) - 1).' more'))
                        <div class="relative mt-4 max-w-sm" x-data="peoplePicker" @click.outside="close" @keydown.escape="escape" @change="recount">
                            <span id="people-{{ $key }}" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Also email these people') }}</span>
                            @if ($members->isEmpty() && $handlers->isEmpty())
                                <p class="text-[12.5px] text-ink-3">{{ __('Nobody else is in this workspace yet. Invite people under People and roles, or add lead owners on the Lead owners page.') }}</p>
                            @else
                                <button type="button" @click="toggle" :aria-expanded="open" aria-haspopup="true" aria-labelledby="people-{{ $key }}" class="flex h-11 w-full items-center justify-between gap-2 rounded-xl border border-line bg-surface px-3 text-start text-[14.5px] outline-none transition focus:border-accent {{ $ring }} disabled:cursor-not-allowed disabled:opacity-60">
                                    <span class="min-w-0 truncate" x-text="label">{{ $pickedLabel }}</span>
                                    <svg viewBox="0 0 24 24" class="size-4 shrink-0 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                </button>
                                <div x-show="open" x-cloak role="group" aria-label="{{ __('Choose people to email') }}" class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border border-line-strong bg-surface p-2 shadow-lg">
                                    <div class="grid gap-1">
                                        @if ($members->isNotEmpty())<p class="px-2 pt-1 text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Team members who sign in') }}</p>@endif
                                        @foreach ($members as $m)
                                            <label class="{{ $row }}"><input type="checkbox" name="{{ $key }}[users][]" value="{{ $m->id }}" data-name="{{ $m->name }}" class="{{ $chk }}" @checked(in_array($m->id, $pickedUsers, true))><span class="min-w-0 break-words">{{ $m->name }}<span class="block text-[12.5px] text-ink-3">Signs in as {{ $m->role }}</span></span></label>
                                        @endforeach
                                        @if ($handlers->isNotEmpty())<p class="px-2 pt-2 text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('People who get leads (no sign-in)') }}</p>@endif
                                        @foreach ($handlers as $handler)
                                            <label class="{{ $row }}"><input type="checkbox" name="{{ $key }}[owners][]" value="{{ $handler->id }}" data-name="{{ $handler->name }}" class="{{ $chk }}" @checked(in_array($handler->id, $pickedOwners, true))><span class="min-w-0 break-words">{{ $handler->name }}<span class="block break-all text-[12.5px] text-ink-3">Gets leads, no sign-in · {{ $handler->email }}</span></span></label>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="mt-4 max-w-sm">
                            <label for="{{ $key }}-slack" class="mb-1.5 block text-[13px] font-medium text-ink-2">{{ __('Slack') }}</label>
                            <select id="{{ $key }}-slack" name="{{ $key }}[slack]" @if ($errors->has("{$key}.slack")) aria-invalid="true" @endif class="h-11 w-full rounded-xl border bg-surface px-3 text-[14.5px] outline-none transition focus:border-accent {{ $ring }} disabled:cursor-not-allowed disabled:opacity-60 {{ $errors->has("{$key}.slack") ? 'border-late' : 'border-line' }}">
                                @foreach (\App\Services\Engage\AlertPlan::slackChoices($key) as $choice)
                                    <option value="{{ $choice }}" @selected($old ? old("{$key}.slack") === $choice : $p['slack'] === $choice)>{{ $slackLabels[$key === 'arrived' ? 'arrived' : 'other'][$choice] }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1.5 text-[12.5px] text-ink-3">{{ $slackOn ? 'Posts go to the Slack channel you linked under Integrations.' : 'Slack is not connected yet. Your choice is saved and used once you connect it under Integrations.' }}</p>
                        </div>

                        <div class="mt-3 max-w-3xl">
                            @unless ($waReady)@if ($p['whatsapp'])<input type="hidden" name="{{ $key }}[whatsapp]" value="1">@endif @endunless
                            <label class="{{ $box }}"><input type="checkbox" name="{{ $key }}[whatsapp]" value="1" class="{{ $chk }}" @checked($old ? old("{$key}.whatsapp") : $p['whatsapp']) @disabled(! $waReady)><span>{{ __('Also send on WhatsApp to owners who allowed it') }}<span class="block text-[12.5px] text-ink-3">{{ $waReady ? 'Each owner is set on the Lead owners page. Meta charges your WhatsApp Business account for each alert; HizFlow adds nothing. Nobody gets more than 20 a day.' : ($waPlan ? 'Not available yet: connect WhatsApp and save the alert template under Integrations.' : 'Not part of your plan. It is included in Growth: see Plan and usage.') }}</span></span></label>
                        </div>

                        @if ($key === 'missed_first')
                            <div class="mt-5 max-w-3xl border-t border-line pt-4">
                                <label class="{{ $box }}"><input type="hidden" name="reassign" value="0"><input type="checkbox" name="reassign" value="1" class="{{ $chk }}" @checked($old ? old('reassign') : $reassign)><span>{{ __('Move the lead to the next best owner') }}<span class="block text-[12.5px] text-ink-3">{{ __('Switch this off to keep the lead with the same owner and only send the alerts above. A lead is never moved twice.') }}</span></span></label>
                            </div>
                        @endif
                    </section>
                @endforeach

                @if ($admin)
                    <div class="sticky bottom-14 z-10 flex flex-col gap-2 border-t border-line bg-surface/95 px-5 py-3 backdrop-blur sm:flex-row sm:items-center sm:gap-4 md:bottom-0 md:px-8">
                        <button type="submit" class="h-11 w-full whitespace-nowrap rounded-xl bg-accent px-6 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98] sm:w-auto">{{ __('Save alerts') }}</button>
                        <p x-show="dirty" x-cloak class="text-[13px] font-medium text-warn" role="status">{{ __('You have unsaved changes.') }}</p>
                        <p x-show="!dirty" class="hidden text-[12.5px] text-ink-3 sm:block">{{ __('Every alert is also listed in the') }} <a href="{{ route('outbox.index') }}" class="underline">{{ __('Outbox') }}</a>.</p>
                    </div>
                @endif
            </fieldset>
        </form>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[380px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('Good to know') }}">
            <h2 class="{{ $h }}">{{ __('Good to know') }}</h2>
            <ul class="mt-3 grid list-disc gap-2 ps-5 text-[13px] text-ink-2">
                <li>{{ __('The deadline comes from') }} <a href="{{ route('engage.settings') }}" class="underline">{{ __('Response time') }}</a>{{ __('. The automatic WhatsApp reply does not stop it. Only a person making contact does.') }}</li>
                <li>{{ __('An alert is queued the moment something happens. A background job sends it. “Sent” means the mail service or Slack accepted it.') }}</li>
                <li>{{ __('With business hours switched on under Response time, a deadline only counts working minutes, so “deadline missed” alerts arrive during working hours.') }}</li>
                <li>{{ __('A step always tells somebody. If everyone chosen is gone, the manager address is told.') }}</li>
            </ul>
            <p class="mt-5 text-[12.5px] text-ink-3">{{ __('Who gets the lead in the first place is set on the') }} <a href="{{ route('owners.index') }}" class="underline">{{ __('Lead owners') }}</a> {{ __('page: country, customer type, then whoever has the fewest leads today.') }}</p>
        </aside>
    </div>
</div>
@endsection
