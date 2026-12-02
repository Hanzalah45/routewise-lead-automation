@extends('layouts.shell')
@section('title', __('Today'))

@php
    $rows = $queue->map(fn ($r) => [
        'id' => $r['lead']->uuid,
        'name' => $r['lead']->fullName(),
        'initials' => strtoupper(mb_substr($r['lead']->first_name ?: $r['lead']->email, 0, 1).mb_substr($r['lead']->last_name ?? '', 0, 1)),
        'want' => \Illuminate\Support\Str::limit(trim((string) $r['lead']->message) ?: 'No message', 90),
        'full' => \Illuminate\Support\Str::limit(trim((string) $r['lead']->message) ?: 'No message', 500),
        'countryName' => \App\Support\Countries::all()[strtoupper((string) $r['lead']->country)] ?? strtoupper((string) $r['lead']->country),
        'company' => $r['lead']->company,
        'source' => $r['lead']->source?->name ?? 'Direct',
        'country' => strtoupper((string) $r['lead']->country),
        'owner' => $r['lead']->owner?->name,
        'due' => $r['due_ms'],
        'zone' => $r['zone'],
        'action' => $r['action'],
        'href' => $r['action'] === 'Call' ? 'tel:'.preg_replace('/[^\d+]/', '', (string) ($r['lead']->phone_e164 ?: $r['lead']->phone)) : ($r['action'] === 'Email' ? 'mailto:'.$r['lead']->email : route('leads.focus', $r['lead']->uuid)),
        'dueAt' => \Illuminate\Support\Carbon::createFromTimestampMs($r['due_ms'])->setTimezone($zone)->format('g:i A, j M'),
        'phone' => $r['lead']->phone,
        'email' => $r['lead']->email,
        'person' => $r['needs_person'],
        'url' => route('leads.focus', $r['lead']->uuid),
        'hue' => crc32($r['lead']->fullName()) % 6,
        'kind' => (function ($s) {
            $s = strtolower($s);
            return preg_match('/\b(meta|facebook|ads?)\b/', $s) ? 'ad'
                : (str_contains($s, 'mail') || str_contains($s, 'typeform') ? 'mail'
                : (str_contains($s, 'phone') || str_contains($s, 'call') ? 'phone' : 'web'));
        })($r['lead']->source?->name ?? ''),
        'events' => collect($r['events'])->map(fn ($e) => [
            'id' => $e->id,
            'text' => \Illuminate\Support\Str::limit($e->friendly(), 70),
            'when' => \Illuminate\Support\Carbon::parse($e->created_at)->diffForHumans(null, true, true),
        ])->all(),
    ])->values();
    $icons = [
        'web' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM3 12h18M12 3c2.5 2.7 3.8 5.7 3.8 9s-1.3 6.3-3.8 9c-2.5-2.7-3.8-5.7-3.8-9S9.5 5.7 12 3Z',
        'ad' => 'M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1ZM15.5 8.5a5 5 0 0 1 0 7M18 6a8.5 8.5 0 0 1 0 12',
        'mail' => 'M4 6h16a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1ZM3 7l9 6 9-6',
        'phone' => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z',
    ];
    $hour = now(app(\App\Support\WorkspaceTime::class)->zone())->hour;
    $greeting = $hour < 12 ? __('Good morning') : ($hour < 18 ? __('Good afternoon') : __('Good evening'));
@endphp

@section('content')
<div x-data="today" data-today-root data-rows='@json($rows)' class="flex min-h-0 flex-1">
    <p class="sr-only" role="status" aria-live="polite" x-text="announce"></p>
    <div class="flex min-w-0 flex-1 flex-col">
        <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4 px-5 pt-6 pb-5 md:px-8">
            <div class="min-w-0">
                <p class="text-[13px] text-ink-3">{{ $greeting }}, {{ $firstName }}</p>
                <h1 class="mt-0.5 text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">
                    @if ($queue->isEmpty() && $filtering)
                        {{ __('No lead matches these filters.') }}
                    @elseif ($queue->isEmpty())
                        {{ __('Everyone has been answered.') }}
                    @else
                        {{ trans_choice('{1} :count lead needs a first reply|[2,*] :count leads need a first reply', $matchTotal, ['count' => number_format($matchTotal)]) }}
                    @endif
                </h1>
                @if ($actionLine)<p class="mt-1.5 max-w-xl text-[14px] text-ink-2">{{ $actionLine }}</p>@endif
            </div>
            <div class="ms-auto flex flex-wrap items-center gap-3">
                <form action="{{ route('leads.index') }}" method="get" role="search" class="relative hidden 2xl:block">
                    <svg viewBox="0 0 24 24" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" name="q" maxlength="100" placeholder="{{ __('Search leads') }}" aria-label="{{ __('Search leads') }}" class="h-10 w-56 rounded-xl border border-line bg-surface-2 ps-9 pe-3 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:w-72 focus:border-accent focus:bg-surface">
                </form>
                <div class="text-end leading-tight" x-data="workspaceClock" data-zone="{{ $zone }}">
                    <div class="clock text-[15px] font-medium" x-text="text"></div>
                    <div class="text-[12px] text-ink-3">Workspace time · {{ $zoneLabel }}</div>
                </div>
                {{-- A phone's bottom bar keeps the working places, so the dashboard is linked from here. --}}
                <a href="{{ route('dashboard') }}" class="inline-flex h-10 items-center rounded-xl border border-line-strong bg-surface px-4 text-[13.5px] font-medium text-ink transition hover:bg-surface-3 md:hidden">{{ __('Dashboard') }}</a>
                <a href="{{ route('leads.create') }}" class="inline-flex h-10 items-center gap-1.5 rounded-xl border border-line-strong bg-surface px-4 text-[13.5px] font-medium text-ink transition hover:bg-surface-3 active:scale-[.98]">
                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                    Add lead
                </a>
            </div>
        </header>

        @if ($hasSample)
            <p class="mx-5 mb-3 rounded-xl bg-accent-soft px-4 py-2 text-[13px] text-ink-2 md:mx-8" role="note"><b class="font-medium text-ink">{{ __('You are looking at practice leads.') }}</b> {{ __('They let you explore HizFlow and never reach your real customers. Alerts for them go to made-up people.') }} <a href="{{ route('workspace.edit') }}#sample-data" class="font-medium text-accent underline">{{ __('Remove them when you are ready') }}</a>.</p>
        @endif
        @if ($sourceProblems->isNotEmpty())
            <div class="mx-5 mb-3 grid gap-0.5 rounded-xl bg-late-soft px-4 py-2 text-[13px] text-late md:mx-8" role="alert">
                @foreach ($sourceProblems as $p)
                    <p>@if ($loop->first)<b class="font-medium">{{ __('A lead source needs attention: new customers may be waiting without you knowing.') }}</b> @endif{{ $p['source']->name }}: {{ $p['text'] }} @if ($loop->last)<a href="{{ route('sources.index') }}" class="font-medium underline">{{ __('Open lead sources') }}</a>@endif</p>
                @endforeach
            </div>
        @endif
        @if ($alertProblems !== [])
            <div class="mx-5 mb-3 grid gap-0.5 rounded-xl bg-warn-soft px-4 py-2 text-[13px] text-warn md:mx-8" role="status">
                @foreach ($alertProblems as $problem)
                    <p>@if ($loop->first)<b class="font-medium">{{ __('Some alerts cannot reach anyone yet.') }}</b> @endif{{ $problem['text'] }} <a href="{{ $problem['href'] }}" class="font-medium underline">{{ $problem['link'] }}</a></p>
                @endforeach
            </div>
        @endif

        <div x-show="hasNotice" x-cloak class="mx-5 mb-3 flex items-center gap-3 rounded-xl bg-warn-soft px-4 py-2.5 text-[13px] text-warn md:mx-8" role="status"><span class="flex-1" x-text="notice"></span><button type="button" @click="dismissNotice" class="font-medium underline">{{ __('Dismiss') }}</button></div>
                <div x-data="filterBox" data-open="{{ $filtering ? 1 : 0 }}">
            <div class="px-5 pb-3 md:hidden"><button type="button" @click="toggle" class="inline-flex h-10 items-center gap-2 rounded-xl border border-line px-4 text-[13.5px] font-medium text-ink-2" x-text="buttonLabel">{{ __('Filters') }}</button>@if ($filtering)<span class="ms-3 text-[13px] text-ink-3">Showing {{ number_format($matchTotal) }} of {{ number_format($waitingTotal) }}</span>@endif</div>
        <form method="get" action="{{ route('today') }}" x-data="autoSubmit" class="flex-wrap items-center gap-2 px-5 pb-4 md:px-8" :class="boxClass" aria-label="{{ __('Filter the waiting leads') }}">
            <div class="relative min-w-[200px] flex-1 md:max-w-[260px]">
                <svg viewBox="0 0 24 24" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" name="q" @input="type" @search="type" value="{{ request('q') }}" maxlength="80" placeholder="{{ __('Name, email or company') }}" aria-label="{{ __('Search waiting leads') }}" class="h-10 w-full rounded-xl border border-line bg-surface-2 ps-9 pe-3 text-[13.5px] outline-none transition placeholder:text-ink-3 focus:border-accent focus:bg-surface">
            </div>
            <x-ui.pick name="when" label="{{ __('Deadline') }}" :value="request('when')" :options="['' => __('Any deadline'), 'overdue' => __('Overdue'), 'soon' => __('Due within 5 minutes'), 'later' => __('Due later')]"/>
            <x-ui.pick name="owner" label="{{ __('Owner') }}" :value="request('owner')" :options="collect(['' => 'Any owner', 'none' => 'Unassigned'])->union($owners->pluck('name', 'id')->all())->all()"/>
            <x-ui.pick name="source" label="{{ __('Source') }}" :value="request('source')" :options="collect(['' => 'Any source'])->union($sources->pluck('name', 'id')->all())->all()"/>
            <button class="sr-only" type="submit">{{ __('Apply filters') }}</button>
            @if ($filtering)
                <a href="{{ route('today') }}" class="h-10 content-center rounded-xl px-3 text-[13.5px] font-medium text-ink-3 hover:text-ink">{{ __('Clear') }}</a>
                <span class="hidden text-[13px] text-ink-3 md:inline">Showing {{ number_format($matchTotal) }} of {{ number_format($waitingTotal) }}</span>
            @endif
        </form>
        </div>

        <div class="flex flex-wrap items-center gap-x-8 gap-y-1 border-y border-line px-5 py-2.5 md:px-8">
            <div><span class="clock text-[22px] font-semibold">{{ number_format($matchTotal) }}</span> <span class="ms-1 text-[12px] text-ink-3">{{ __('waiting for a first reply') }}</span></div>
            <div><span class="clock text-[22px] font-semibold {{ $overdue ? 'text-late' : '' }}">{{ number_format($overdue) }}</span> <span class="ms-1 text-[12px] text-ink-3">{{ trans_choice('{1} is past the deadline|[0,*] are past the deadline', $overdue) }}</span></div>
            @unless ($filtering)<div><span class="clock text-[22px] font-semibold">{{ $contactedToday }}</span> <span class="ms-1 text-[12px] text-ink-3">{{ trans_choice('{1} first reply sent today|[0,*] first replies sent today', $contactedToday) }}</span></div>@endunless
            <div class="hidden w-full text-[12.5px] text-ink-3 md:block md:text-end xl:ms-auto xl:w-auto"><span x-show="failed" x-cloak class="text-warn">{{ __('Could not update. Trying again.') }} </span><span>{{ __('Live · updated :time', ['time' => now(app(\App\Support\WorkspaceTime::class)->zone())->format('g:i:s A')]) }}</span></div>
        </div>

        <div data-today-list class="min-h-0 flex-1 overflow-y-auto pb-6">
            @if ($queue->isEmpty())
                <div class="mx-auto grid max-w-sm place-items-center gap-3 px-6 py-24 text-center">
                    <span class="grid size-12 place-items-center rounded-2xl {{ $filtering ? 'bg-surface-3 text-ink-3' : 'bg-ok-soft text-ok' }}"><svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $filtering ? 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14ZM20 20l-3.5-3.5' : 'm5 12 5 5 9-10' }}"/></svg></span>
                    <p class="text-[15px] font-medium">{{ $filtering ? 'Nothing matches.' : 'Nothing is waiting.' }}</p>
                    <p class="text-[13px] text-ink-3">{{ $filtering ? 'Try fewer filters, or clear them to see everyone who is waiting.' : 'New leads appear here within about 20 seconds, with the reply timer already running.' }}</p>
                    @unless ($filtering)<a href="{{ route('leads.create') }}" class="mt-1 inline-flex h-10 items-center rounded-xl bg-accent px-4 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90">{{ __('Add a lead by hand') }}</a>@endunless
                </div>
            @else
            <div class="hidden items-center gap-3 border-b border-line px-5 py-2 text-[12px] font-medium uppercase tracking-wide text-ink-3 sm:flex md:gap-4 md:px-8" aria-hidden="true">
                <span class="w-[104px] shrink-0">{{ __('Reply timer') }}</span>
                <span class="size-9 shrink-0"></span>
                <span class="min-w-0 flex-1">{{ __('Lead and message') }}</span>
                <span class="hidden w-[120px] shrink-0 xl:block">{{ __('Owner') }}</span>
                <span class="hidden w-[150px] shrink-0 2xl:block">{{ __('Source') }}</span>
                <span class="w-[130px] shrink-0" title="{{ __('The lead\'s local time, estimated from their country') }}">{{ __('Lead\'s time (est.)') }}</span>
                <span class="w-[100px] shrink-0"></span>
            </div>
            <ul role="list">
                @foreach ($rows as $r)
                <li class="rise" style="--i: {{ $loop->index }}">
                    <div x-data="leadRow" data-id="{{ $r['id'] }}" data-due="{{ $r['due'] }}" data-zone="{{ $r['zone'] }}" @click="pick" @keydown.enter="pick" tabindex="0" role="button"
                         :class="rowClass"
                         class="group relative flex min-h-[60px] cursor-pointer items-center gap-3 border-b border-line px-5 py-2.5 transition-colors md:gap-4 md:px-8">
                        <span :class="railClass"></span>
                        <div class="w-[104px] shrink-0">
                            <div :class="clockClass" x-text="clock"></div>
                            <div :class="captionClass" x-text="clockCaption"></div>
                        </div>
                        <span class="av av-{{ $r['hue'] }} hidden size-9 shrink-0 place-items-center rounded-full text-[12px] font-semibold sm:grid">{{ $r['initials'] }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                {{-- A real link on every width: on screens too narrow for the side panel it is the only way to open the lead. --}}
                                <a href="{{ $r['url'] }}" @click.stop class="break-words text-[15px] font-semibold hover:underline md:truncate">{{ $r['name'] }}</a>
                                @if ($r['person'])<span class="shrink-0 rounded-md bg-late-soft px-1.5 py-0.5 text-[12px] font-medium text-late">{{ __('Needs a person') }}</span>@endif
                            </div>
                            <div class="truncate text-[13.5px] text-ink-2">{{ $r['want'] }}</div>
                            <div class="truncate text-[12px] xl:hidden {{ $r['owner'] ? 'text-ink-3' : 'font-medium text-late' }}">{{ $r['owner'] ? 'Owner: '.$r['owner'] : 'Unassigned' }}</div>
                        </div>
                        <div class="hidden w-[120px] shrink-0 truncate text-[12.5px] xl:block {{ $r['owner'] ? 'text-ink-2' : 'font-medium text-late' }}">{{ $r['owner'] ?: 'Unassigned' }}</div>
                        <div class="hidden w-[150px] shrink-0 items-center gap-2 text-[12.5px] text-ink-3 2xl:flex">
                            <svg viewBox="0 0 24 24" class="size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icons[$r['kind']] }}"/></svg>
                            <div class="min-w-0">
                                <div class="truncate">{{ $r['source'] }}</div>
                                <div class="truncate text-[12px]">{{ $r['company'] ?: '—' }}</div>
                            </div>
                        </div>
                        @if ($r['zone'])
                        <div class="hidden w-[130px] shrink-0 text-[12.5px] sm:block">
                            <div class="flex items-center gap-1.5"><span :class="dotClass"></span><span class="clock" x-text="localText"></span></div>
                            <div class="max-w-[130px] truncate text-[12px] text-ink-3" title="{{ $r['countryName'] }}: time estimated from the country">{{ $r['countryName'] }}</div>
                        </div>
                        @else
                        <div class="hidden w-[130px] shrink-0 text-[12.5px] text-ink-3 sm:block">—</div>
                        @endif
                        <a href="{{ $r['href'] }}" aria-label="{{ $r['action'] }} {{ $r['name'] }}" title="{{ $r['action'] === 'Call' ? 'Opens your phone or calling app' : 'Opens your email app' }}" @click.stop class="inline-flex h-11 w-[100px] shrink-0 items-center justify-center gap-1.5 rounded-xl border border-line-strong bg-surface px-4 text-[13.5px] font-medium transition group-hover:border-accent group-hover:bg-accent-soft group-hover:text-accent focus-visible:border-accent focus-visible:bg-accent-soft focus-visible:text-accent active:scale-[.97]"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icons[$r['action'] === 'Call' ? 'phone' : 'mail'] }}"/></svg>{{ $r['action'] }}</a>
                    </div>
                </li>
                @endforeach
            </ul>
            <x-ui.pager :page="$page" noun="waiting leads"/>
            @unless ($page->hasMorePages())<p class="px-8 pb-2 text-[12.5px] text-ink-3">{{ __('That is everyone waiting for a first reply. New leads appear here within about 20 seconds.') }}</p>@endunless
            @endif
        </div>
    </div>

    @unless ($queue->isEmpty())
    <aside class="glass m-3 ms-0 hidden w-[320px] shrink-0 flex-col rounded-2xl border border-line shadow-pop xl:flex" aria-label="{{ __('Selected lead') }}">
        <template x-if="has">
            <div class="flex h-full flex-col">
                <div class="px-6 pt-7">
                    <span :class="curAvatar" x-text="cur.initials"></span>
                    <h2 class="mt-3 text-[18px] font-semibold tracking-tight" x-text="cur.name"></h2>
                    <p class="text-[13px] text-ink-3" x-text="curSub"></p>
                </div>
                <div :class="curBox">
                    <div :class="curBoxLabel" x-text="curClockLabel"></div>
                    <div :class="curBoxClock" x-text="curClock"></div>
                    <div class="mt-1.5 text-[12px] text-ink-3" x-text="curDue"></div>
                </div>
                <div class="px-6 pt-4">
                    <a :href="cur.href" class="inline-flex h-11 w-full items-center justify-center rounded-xl bg-accent text-[14px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]" x-text="curAction"></a>
                    <a :href="cur.url" class="mt-2 block text-center text-[12.5px] text-ink-3 underline-offset-2 hover:text-ink hover:underline">{{ __('Already replied? Open the lead to record it') }}</a>
                </div>
                <div class="px-6 pt-5">
                    <div class="text-[12px] font-medium uppercase tracking-wide text-ink-3">{{ __('They wrote') }}</div>
                    <p class="mt-1.5 text-[13.5px] leading-relaxed text-ink-2" x-text="cur.full"></p>
                </div>
                <dl class="mt-5 grid gap-3 px-6 text-[13px]">
                    <div class="flex justify-between gap-4"><dt class="text-ink-3">{{ __('Source') }}</dt><dd class="min-w-0 truncate" x-text="cur.source"></dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-ink-3">{{ __('Owner') }}</dt><dd class="min-w-0 truncate" :class="curOwnerClass" x-text="curOwner"></dd></div>
                    <div class="flex justify-between gap-4" x-show="curHasPhone" x-cloak><dt class="text-ink-3">{{ __('Phone') }}</dt><dd class="clock min-w-0 truncate" x-text="cur.phone"></dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-ink-3">{{ __('Email') }}</dt><dd class="min-w-0 truncate" x-text="cur.email"></dd></div>
                </dl>
                <div class="mt-6 min-h-0 flex-1 overflow-y-auto px-6" x-show="curHasEvents" x-cloak>
                    <div class="text-[12px] font-medium uppercase tracking-wide text-ink-3">{{ __('Activity') }}</div>
                    <ol class="mt-3 grid gap-3 border-s border-line ps-4">
                        <template x-for="e in cur.events" :key="e.id">
                            <li class="relative text-[12.5px] leading-snug text-ink-2">
                                <span class="absolute -start-[21px] top-1.5 size-2 rounded-full border-2 border-surface bg-line-strong"></span>
                                <span x-text="e.text"></span>
                                <span class="ms-1 text-ink-3" x-text="e.when"></span>
                            </li>
                        </template>
                    </ol>
                </div>
                <div class="mt-auto p-6 pt-3">
                    <a :href="cur.url" class="inline-flex h-10 w-full items-center justify-center rounded-xl text-[13px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Open this lead') }}</a>
                </div>
            </div>
        </template>
    </aside>
    @endunless
</div>
@endsection
