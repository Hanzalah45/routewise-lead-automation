@extends('layouts.shell')
@section('title', __('Inbox'))

@php
    $ic = [
        'mail' => 'M4 6h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1ZM3 7l9 6 9-6',
        'chat' => 'M21 12a8 8 0 0 1-11.5 7.2L4 20l1-4.5A8 8 0 1 1 21 12Z',
        'inbox' => 'M21 12.5V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h8M3 8l9 6 9-6',
    ];
    $initials = fn ($l) => strtoupper(mb_substr($l->first_name ?: $l->email, 0, 1).mb_substr($l->last_name ?? '', 0, 1));
    $hue = fn ($l) => crc32($l->fullName()) % 6;
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col md:flex-row">
    {{-- The people who wrote --}}
    <section class="{{ $chosen && $tab !== 'unmatched' ? 'hidden xl:flex' : 'flex' }} min-h-0 w-full shrink-0 flex-col border-line xl:w-[360px] xl:border-e" aria-label="{{ __('Conversations') }}">
        <header class="px-5 pt-6 pb-3 md:px-6">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Inbox') }}</h1>
            <nav class="mt-4 flex gap-1 text-[13px]" aria-label="{{ __('Filter') }}">
                @foreach (['reply' => 'To reply', 'all' => 'All', 'unmatched' => 'Unmatched'] as $key => $label)
                    @continue($key === 'unmatched' && ! $review)
                    <a href="{{ route('inbox.focus', ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif
                       class="whitespace-nowrap rounded-lg px-3 py-2.5 font-medium transition md:py-1.5 {{ $tab === $key ? 'bg-surface-3 text-ink' : 'text-ink-3 hover:text-ink' }}">
                        {{ $label }} <span class="ms-1 text-ink-3">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </nav>
        </header>

        @unless (\App\Services\Email\InboundEmailConnection::isConnected())
            <p class="mx-5 mb-3 rounded-xl bg-warn-soft px-3.5 py-2.5 text-[12.5px] text-warn md:mx-6" role="note">{{ __('Customer emails are not arriving here yet: no inbound email address is set up.') }} <a href="{{ route('integrations.index') }}#mailbox" class="font-medium underline">{{ __('See Integrations') }}</a>.</p>
        @endunless

        <div class="min-h-0 flex-1 overflow-y-auto">
            @if ($tab === 'unmatched')
                <p class="px-6 py-4 text-[13px] text-ink-3">{{ __('Messages that could not be matched to one lead are shown beside this list (below it on a small screen).') }}</p>
            @else
                <ul role="list">
                    @forelse ($list as $m)
                        @php($active = $lead && $m->lead_id === $lead->id)
                        <li class="rise" style="--i: {{ min($loop->index, 8) }}">
                            <a href="{{ route('inbox.focus', ['tab' => $tab, 'lead' => $m->lead->uuid]) }}"
                               class="flex gap-3 border-b border-line px-5 py-3.5 transition-colors md:px-6 {{ $active ? 'bg-surface-2' : 'hover:bg-surface-2' }}">
                                <span class="av av-{{ $hue($m->lead) }} grid size-10 shrink-0 place-items-center rounded-full text-[13px] font-semibold">{{ $initials($m->lead) }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-baseline justify-between gap-3">
                                        <span class="flex min-w-0 items-center gap-1.5"><span class="truncate text-[14.5px] {{ $m->direction === 'in' ? 'font-semibold' : 'font-medium' }}">{{ $m->lead->fullName() }}</span>@if ($m->lead->handover_at)<span class="shrink-0 rounded-md bg-late-soft px-1.5 py-0.5 text-[11px] font-medium text-late">{{ __('Needs a person') }}</span>@endif</span>
                                        <span class="shrink-0 text-[12px] text-ink-3">{{ $m->created_at->diffForHumans(null, true, true) }} ago</span>
                                    </span>
                                    <span class="mt-0.5 flex items-center gap-1.5 text-[13px] text-ink-2">
                                        <svg viewBox="0 0 24 24" class="size-3.5 shrink-0 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $m->channel === 'email' ? $ic['mail'] : $ic['chat'] }}"/></svg>
                                        <span class="truncate">{{ $m->direction === 'in' ? '' : 'You: ' }}{{ \Illuminate\Support\Str::limit(trim((string) ($m->subject ? $m->subject.' — ' : '').$m->body), 90) }}</span>
                                    </span>
                                    @if ($m->direction === 'in')
                                        <span class="mt-1.5 inline-flex items-center gap-1.5 text-[12px] font-medium text-warn"><span class="size-1.5 rounded-full bg-warn"></span>{{ __('Waiting for your reply') }}</span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @empty
                        <li class="px-6 py-16 text-center">
                            <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-ok-soft text-ok"><svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5 9-10"/></svg></span>
                            <p class="mt-3 text-[15px] font-medium">{{ $tab === 'reply' ? 'Nobody is waiting for a reply.' : 'No conversations yet.' }}</p>
                            <p class="mt-1 text-[13px] text-ink-3">{{ __('Replies arrive here through the email and WhatsApp channels you connected.') }}</p>
                        </li>
                    @endforelse
                </ul>
                @if ($list->total() > 0)
                    <div class="flex items-center justify-between gap-2 px-5 py-3 text-[12.5px] text-ink-3 md:px-6">
                        <span>{{ number_format($list->firstItem()) }}–{{ number_format($list->lastItem()) }} of {{ number_format($list->total()) }}</span>
                        <span class="flex gap-1">
                            @if ($list->previousPageUrl())<a href="{{ $list->previousPageUrl() }}" class="rounded-lg px-2.5 py-1.5 font-medium text-ink-2 hover:bg-surface-3">Newer</a>@endif
                            @if ($list->nextPageUrl())<a href="{{ $list->nextPageUrl() }}" class="rounded-lg px-2.5 py-1.5 font-medium text-ink-2 hover:bg-surface-3">Older</a>@endif
                        </span>
                    </div>
                @endif
            @endif
        </div>
    </section>

    {{-- The conversation --}}
    <section class="{{ $chosen ? 'flex' : 'hidden xl:flex' }} min-h-0 min-w-0 flex-1 flex-col" aria-label="{{ __('Conversation') }}">
        @if ($tab === 'unmatched')
            <div class="min-h-0 flex-1 overflow-y-auto px-5 py-6 md:px-8">
                <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Could not be matched') }}</h2>
                <ul class="mt-4 grid max-w-2xl gap-4" role="list">
                    @forelse ($unmatched as $u)
                        <li class="rounded-2xl border border-line p-4">
                            <div class="flex items-center justify-between gap-3 text-[12.5px] text-ink-3"><span>{{ ucfirst($u->channel) }} from {{ $u->from_address }}</span><span>{{ $u->received_at->diffForHumans() }}</span></div>
                            <p class="mt-1 text-[14px] font-medium">{{ $u->subject ?: 'No subject' }}</p>
                            <p class="mt-1 whitespace-pre-wrap text-[14px] text-ink-2">{{ \Illuminate\Support\Str::limit($u->body, 400) }}</p>
                            <p class="mt-2 text-[12.5px] text-ink-3">{{ $u->match_state === 'ambiguous' ? 'More than one lead has this address.' : 'No lead has this address.' }}</p>
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <form method="post" action="{{ route('inbox.attach', $u) }}" class="flex gap-2">@csrf
                                    <x-ui.lookup name="lead" :uid="'lead-'.$u->id" label="{{ __('Which lead is this message from?') }}" kind="leads" compact placeholder="{{ __('Search the lead') }}"/>
                                    <button class="h-9 rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3" aria-label="{{ __('Attach this message to the chosen lead') }}">{{ __('Attach') }}</button>
                                </form>
                                <x-ui.confirm-delete :action="route('inbox.dismiss', $u)" method="POST" message="{{ __('This message will not be attached to any lead.') }}" label="{{ __('Dismiss') }}" confirm="{{ __('Yes, dismiss') }}"/>
                            </div>
                            @error('lead_row_'.$u->id)<p class="mt-2 text-[12.5px] text-late">{{ $message }}</p>@enderror
                        </li>
                    @empty
                        <li class="text-[14px] text-ink-3">{{ __('Nothing is waiting for a person to place it.') }}</li>
                    @endforelse
                </ul>
                <x-ui.pager :page="$unmatched" noun="messages"/>
            </div>
        @elseif ($lead)
            <header class="flex flex-wrap items-center gap-x-4 gap-y-3 border-b border-line px-5 py-5 md:px-8">
                <a href="{{ route('inbox.focus', ['tab' => $tab]) }}" class="-ms-1 grid size-10 shrink-0 place-items-center rounded-xl text-ink-2 hover:bg-surface-3 xl:hidden" aria-label="Back to the list"><svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="m15 6-6 6 6 6"/></svg></a>
                <span class="av av-{{ $hue($lead) }} grid size-11 shrink-0 place-items-center rounded-full text-[14px] font-semibold">{{ $initials($lead) }}</span>
                <div class="min-w-0 flex-1">
                    <h2 class="truncate text-[20px] font-semibold tracking-[-0.01em]">{{ $lead->fullName() }}</h2>
                    <p class="truncate text-[13px] text-ink-3">{{ collect([$lead->company, $lead->owner?->name ? 'Owner '.$lead->owner->name : null])->filter()->implode(' · ') }}</p>
                </div>
                <a href="{{ route('leads.show', $lead->uuid) }}#{{ $thread->last()?->channel === 'email' ? 'email' : 'conversation' }}" class="inline-flex h-10 items-center rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90">Reply</a>
                <a href="{{ route('leads.focus', $lead->uuid) }}" class="inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3">Open lead</a>
            </header>
            <div class="min-h-0 flex-1 overflow-y-auto px-5 py-6 md:px-8">
                @if ($threadTotal > $thread->count())
                    <p class="mx-auto mb-5 max-w-2xl text-center text-[12.5px] text-ink-3">Showing the latest {{ $thread->count() }} of {{ number_format($threadTotal) }} messages.
                        <a href="{{ request()->fullUrlWithQuery(['lead' => $lead->uuid, 'thread' => min(500, $threadSize + 50)]) }}" class="ms-1 font-medium text-accent hover:underline">Show 50 earlier messages</a></p>
                @endif
                <ol class="mx-auto grid max-w-2xl gap-4" role="list">
                    @foreach ($thread as $m)
                        @php($in = $m->direction === 'in')
                        <li class="flex {{ $in ? 'justify-start' : 'justify-end' }}">
                            <div class="max-w-[82%]">
                                @if ($m->subject)<p class="mb-1 text-[12.5px] font-medium text-ink-2 {{ $in ? '' : 'text-end' }}">{{ $m->subject }}</p>@endif
                                <div class="whitespace-pre-wrap rounded-2xl px-4 py-2.5 text-[14.5px] leading-relaxed {{ $in ? 'rounded-es-md bg-surface-3 text-ink' : 'rounded-ee-md bg-accent-soft text-ink' }}">{{ $m->body }}</div>
                                @php($st = \App\Support\MessageStates::describe($m))
                                <p class="mt-1 text-[12px] {{ $st['problem'] ? 'font-medium text-late' : 'text-ink-3' }} {{ $in ? '' : 'text-end' }}">{{ \App\Support\MessageStates::line($m) }} · {{ $m->created_at->diffForHumans() }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>
        @else
            <div class="grid flex-1 place-items-center px-6 py-16 text-center">
                <div>
                    <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-surface-3 text-ink-3"><svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic['inbox'] }}"/></svg></span>
                    <p class="mt-3 text-[15px] font-medium">{{ __('Choose a conversation.') }}</p>
                    <p class="mt-1 text-[13px] text-ink-3">{{ __('Email and WhatsApp messages from your leads show up here.') }}</p>
                </div>
            </div>
        @endif
    </section>
</div>
@endsection
