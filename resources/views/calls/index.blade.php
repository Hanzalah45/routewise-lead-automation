@extends('layouts.shell')
@section('title', __('Call scorecards'))

@php
    $review = auth()->user()->can('review');
    $pill = 'inline-flex h-9 items-center gap-1.5 rounded-full px-3 text-[13px] font-medium transition';
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $field = 'h-10 w-full rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition placeholder:text-ink-3 focus:border-accent';
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[12.5px] font-medium text-ink-2 transition hover:bg-surface-3';
    $hasApi = \App\Services\Calls\ZoomConnection::hasApi();
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Calls and call rules') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('The calls your phone system reported, how each one went, and the rules for following up on missed calls. A call joins a lead only when exactly one lead has that number. For the day-to-day list, open') }} <a href="{{ route('calls.focus') }}" class="text-accent hover:underline">{{ __('Recent calls') }}</a>.</p>
    </header>
    @if (! \App\Services\Calls\ZoomConnection::isConnected())
        <p class="mx-5 mb-3 shrink-0 rounded-xl bg-warn-soft px-4 py-2.5 text-[13px] text-warn md:mx-8" role="note">{{ __('No phone system is connected yet, so there are no calls to show. If you use Zoom Phone,') }} <a href="{{ route('integrations.index') }}#zoom" class="font-medium underline">{{ __('connect it under Integrations') }}</a>{{ __('. If you do not, you can ignore this page: the Call button on each lead still opens your own phone.') }}</p>
    @endif

    <nav class="flex shrink-0 flex-wrap gap-1.5 border-t border-line px-5 py-3 md:px-8" aria-label="{{ __('Which calls') }}">
        @foreach ($tabs as $key => $text)
            @continue($key === 'unmatched' && ! $review)
            <a href="{{ route('calls.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif class="{{ $pill }} {{ $tab === $key ? 'bg-accent-soft text-accent' : 'text-ink-2 hover:bg-surface-3' }}">{{ $text }} <span class="clock text-[12px] opacity-80">{{ number_format($counts[$key]) }}</span></a>
        @endforeach
    </nav>

    <div class="hidden shrink-0 items-center gap-x-4 border-y border-line px-5 py-2 text-[12px] font-medium uppercase tracking-wide text-ink-3 xl:flex md:px-8" aria-hidden="true"><span class="w-36 shrink-0">{{ __('When') }}</span><span class="w-48 shrink-0">{{ __('Call') }}</span><span class="min-w-0 flex-1">{{ __('Lead') }}</span><span class="w-52 shrink-0">{{ __('Result') }}</span><span class="w-64 shrink-0">{{ __('Review') }}</span></div>
    <ul role="list" class="shrink-0">
        @forelse ($rows as $c)
            <li class="flex flex-wrap items-start gap-x-4 gap-y-2 border-b border-line px-5 py-3.5 text-[13.5px] md:px-8">
                <span class="clock w-36 shrink-0 text-ink-2">{{ $time->show($c->started_at ?? $c->created_at) }}</span>
                <span class="w-48 shrink-0"><span class="block font-medium">{{ ['inbound' => 'Incoming', 'outbound' => 'Outgoing', 'unknown' => 'Call'][$c->direction] }}</span><span class="clock block break-all text-[12px] text-ink-3">{{ $c->from_number ?? '?' }} to {{ $c->to_number ?? '?' }}</span></span>
                <span class="min-w-0 flex-1 basis-48">
                    @if ($c->lead)
                        <a href="{{ route('leads.show', $c->lead) }}#calls" class="font-medium text-accent hover:underline">{{ $c->lead->fullName() }}</a>@if ($c->match_state === 'manual')<span class="block text-[12px] text-ink-3">{{ __('Attached by a person') }}</span>@endif
                    @else
                        <span class="text-ink-3">{{ $c->match_state === 'ambiguous' ? 'More than one lead has this number' : 'No lead has this number' }}</span>
                        @if ($review)
                            <form method="post" action="{{ route('calls.attach', $c) }}" class="mt-1.5 flex items-center gap-2">@csrf
                                <x-ui.lookup name="lead" :uid="'lead-'.$c->id" label="{{ __('Which lead was this call with?') }}" kind="leads" compact placeholder="{{ __('Search the lead') }}"/>
                                <button type="submit" class="{{ $btn }}">{{ __('Attach') }}</button>
                            </form>
                            @error('lead_row_'.$c->id)<p class="mt-1 text-[12px] text-late">{{ $message }}</p>@enderror
                        @endif
                    @endif
                </span>
                <span class="w-52 shrink-0">{{ \App\Models\CallRecord::STATUSES[$c->status] }}@if ($c->talk_seconds)<span class="block text-[12px] text-ink-3">Talk time {{ intdiv($c->talk_seconds, 60) }} min {{ $c->talk_seconds % 60 }} s</span>@endif
                    @if ($c->has_recording)
                        @if ($review && $hasApi)<audio controls preload="none" class="mt-1.5 block h-9 w-full max-w-[240px]" src="{{ route('calls.recording', $c) }}"></audio>
                        @else<span class="block text-[12px] text-ink-3">{{ __('Recording exists in Zoom (not played here)') }}</span>@endif
                    @endif
                </span>
                <span class="w-64 shrink-0">
                    @if ($c->review_status === 'reviewed')
                        <span class="rounded-full bg-ok-soft px-2 py-0.5 text-[12px] font-medium text-ok">{{ __('Reviewed') }}</span><span class="mt-1 block text-[12px] text-ink-3">{{ $c->reviewer?->name }}@if ($c->review_note): {{ $c->review_note }}@endif</span>
                    @elseif ($review && $c->lead_id && $c->isFinal())
                        <form method="post" action="{{ route('calls.review', $c) }}" class="flex items-center gap-2">@csrf
                            <label class="sr-only" for="note-{{ $c->id }}">Review note (optional)</label>
                            <input id="note-{{ $c->id }}" name="note" maxlength="500" placeholder="Note (optional)" class="h-8 min-w-0 flex-1 rounded-lg border border-line bg-surface px-2.5 text-[12.5px] outline-none focus:border-accent">
                            <button type="submit" class="{{ $btn }}">{{ __('Mark reviewed') }}</button>
                        </form>
                    @else
                        <span class="text-ink-3">{{ __('Not reviewed') }}</span>
                    @endif
                </span>
            </li>
        @empty
            <li class="px-6 py-16 text-center text-[14px] text-ink-3">{{ __('No calls here.') }}</li>
        @endforelse
    </ul>
    <x-ui.pager :page="$rows" noun="calls"/>

    @if ($review)
        <section class="shrink-0 border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Call settings') }}">
            <h2 class="{{ $h }}">{{ __('Call settings') }}</h2>
            <p class="mt-1 text-[12.5px] text-ink-3">{{ __('For managers, admins and owners.') }}</p>
            @error('settings')<p class="mt-3 max-w-3xl rounded-xl bg-late-soft px-4 py-2.5 text-[13px] text-late" role="alert">{{ $message }}</p>@enderror
            <form method="post" action="{{ route('calls.settings') }}" novalidate class="mt-4 grid max-w-4xl gap-6 lg:grid-cols-2">@csrf @method('PUT')
                <div class="lg:col-span-2">
                    <label class="flex cursor-pointer items-center gap-2.5 text-[14px]"><input type="hidden" name="embedded_dialer" value="0"><input type="checkbox" name="embedded_dialer" value="1" class="size-4 accent-[var(--accent)]" @checked(old('embedded_dialer', \App\Support\CallSettings::embeddedDialer()))>{{ __('Show the Zoom Phone dialer inside HizFlow') }}</label>
                    <p class="mt-1.5 max-w-3xl text-[12.5px] text-ink-3">{{ __('Turn on only after Zoom is set up for it: the "Zoom Phone Smart Embed" app is installed in your Zoom account with this site\'s address in its approved domains, "Automatically Call From Third Party Apps" is on in Zoom Phone settings, and each person is signed in to the Zoom desktop app. Without that the dialer panel stays empty.') }}</p>
                </div>
                <div class="grid content-start gap-4">
                    <div>
                        <label class="flex cursor-pointer items-start gap-2.5 text-[14px]"><input type="hidden" name="auto_callback" value="0"><input type="checkbox" name="auto_callback" value="1" class="mt-1 size-4 accent-[var(--accent)]" @checked(old('auto_callback', \App\Support\CallSettings::autoCallback()))>{{ __('A missed incoming call from a known lead creates a "call back" follow-up') }}</label>
                    </div>
                    <x-ui.f-input name="callback_minutes" id="cs-min" label="{{ __('Call back after (minutes)') }}" type="number" required min="5" max="1440" step="1" inputmode="numeric" :value="\App\Support\CallSettings::callbackMinutes()" hint="{{ __('5 to 1,440. One follow-up per missed call, and none if the lead already has an open call follow-up.') }}"/>
                    <x-ui.f-input name="watch_words" id="cs-words" label="{{ __('Words to flag in transcripts') }}" maxlength="1200" :value="implode(', ', \App\Support\CallSettings::watchWords())" placeholder="{{ __('competitor name, refund, cancel') }}" hint="{{ __('Separated by commas. A flag only says the word appears in the transcript.') }}"/>
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-medium text-ink-2" for="cs-rubric">{{ __('Scorecard criteria') }} <span class="text-late" aria-hidden="true">*</span><span class="sr-only">{{ __('(required)') }}</span></label>
                    <textarea id="cs-rubric" name="rubric" rows="8" maxlength="2500" required aria-required="true" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-[14px] outline-none transition focus:border-accent">{{ old('rubric', collect(\App\Support\CallSettings::rubric())->map(fn ($r) => $r['label'].' | '.$r['weight'])->implode("\n")) }}</textarea>
                    @error('rubric')<p class="mt-1.5 text-[12.5px] text-late">{{ $message }}</p>@enderror
                    <p class="mt-1.5 text-[12.5px] text-ink-3">One per line: description | weight (1 to 100), up to {{ \App\Support\CallSettings::MAX_CRITERIA }} lines, for example <span class="clock">{{ __('Asked what the lead needs | 30') }}</span>{{ __('. Old scores keep the criteria they were given.') }}</p>
                </div>
                <div class="flex items-center gap-4 lg:col-span-2"><button type="submit" class="h-11 rounded-xl bg-accent px-6 text-[14.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Save call settings') }}</button><p class="text-[12.5px] text-ink-3"><span class="text-late">*</span> {{ __('Required') }}</p></div>
            </form>
        </section>
    @endif

    <p class="max-w-4xl shrink-0 border-t border-line px-5 py-5 text-[12.5px] leading-5 text-ink-3 md:px-8">{{ __('"Connected" means the phone system says the call was answered. It does not say anything useful was discussed, so it never counts as first contact until a person confirms it on the lead.') }}</p>
</div>
@endsection
