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
        <a href="{{ route('today') }}" class="text-ink-3 transition hover:text-ink">Today</a>
        <svg viewBox="0 0 24 24" class="size-3.5 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic['chev'] }}"/></svg>
        <span class="truncate font-medium">{{ $lead->fullName() }}</span>
        <a href="{{ route('leads.show', $lead->uuid) }}" class="ms-auto shrink-0 text-ink-3 transition hover:text-ink">Meetings, follow-ups and CRM</a>
    </div>

    {{-- Header: the person, the one sentence, the clock, the one action --}}
    <header class="flex flex-col gap-6 border-t border-line px-5 pt-7 pb-6 md:flex-row md:flex-wrap md:items-start md:justify-between md:gap-x-10 md:px-8">
        <div class="flex w-full min-w-0 gap-5 md:max-w-2xl md:flex-1">
            <span class="av av-{{ $hue }} hidden size-[64px] shrink-0 place-items-center rounded-full text-[20px] font-semibold sm:grid">{{ $initials }}</span>
            <div class="min-w-0">
                <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em] md:text-[32px] md:leading-[38px]">{{ $lead->fullName() }}</h1>
                <p class="mt-1 text-[14px] text-ink-3">{{ collect([$lead->job_title, $lead->company])->filter()->implode(' · ') ?: 'No role or company on file' }}</p>
                <p class="mt-3 text-[15px] leading-relaxed text-ink">{{ $line }}</p>
                <div class="mt-4 flex flex-wrap items-center gap-2 text-[12.5px]">
                    <span class="rounded-full border border-line px-2.5 py-1 text-ink-2">{{ ucfirst((string) $lead->tier) }} · score {{ $lead->score }}</span>
                    <span class="rounded-full border border-line px-2.5 py-1 text-ink-2">{{ $lead->source?->name ?? 'Direct' }}</span>
                    <span class="rounded-full border border-line px-2.5 py-1 text-ink-2">{{ $lead->owner?->name ?? 'Not assigned' }}</span>
                    @if ($localTime)<span class="rounded-full border border-line px-2.5 py-1 text-ink-2">{{ $localTime }} there · estimated</span>@endif
                </div>
            </div>
        </div>

        <div class="flex w-full flex-col items-start gap-4 md:w-auto md:items-end">
            @if ($waiting)
                <div x-data="focusClock" data-due="{{ $dueMs }}" class="md:text-end">
                    <div :class="captionClass" x-text="caption"></div>
                    <div :class="clockClass" x-text="label"></div>
                </div>
            @endif
            <div class="flex w-full flex-wrap items-center gap-x-5 gap-y-3 md:w-auto">
                <a href="{{ $href }}" class="inline-flex h-12 flex-1 items-center justify-center gap-2 md:flex-none rounded-xl bg-accent px-6 text-[15px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">
                    <svg viewBox="0 0 24 24" class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $action === 'Call' ? $ic['phone'] : $ic['mail'] }}"/></svg>
                    {{ $action }} now
                </a>
                @if ($action === 'Call' && $lead->email)<a href="mailto:{{ $lead->email }}" class="text-[14px] font-medium text-ink-2 transition hover:text-accent">Email</a>@endif
                @if ($waLink)<a href="{{ $waLink }}" target="_blank" rel="noopener" class="text-[14px] font-medium text-ink-2 transition hover:text-accent">WhatsApp</a>@endif
            </div>
        </div>
    </header>

    {{-- Activity first, the facts beside it --}}
    <div class="flex min-h-0 flex-1 flex-col border-t border-line lg:flex-row">
        <section class="min-w-0 flex-1 px-5 py-6 md:px-8" aria-label="Activity">
            <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">Activity</h2>
            @if ($feed->isEmpty())
                <p class="mt-4 text-[14px] text-ink-3">Nothing has happened yet. The first call or message will appear here.</p>
            @else
            <ol class="mt-5 grid max-w-2xl gap-6">
                @foreach ($feed as $item)
                    @php
                        $tone = ['alert' => ['bg-late-soft', 'text-late', 'alert'], 'in' => ['bg-accent-soft', 'text-accent', 'chat'], 'out' => ['bg-ok-soft', 'text-ok', 'chat'], 'event' => ['bg-surface-3', 'text-ink-3', 'inbound']][$item['kind']];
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
            @endif
        </section>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[340px] lg:border-s lg:border-t-0 lg:px-6" aria-label="About this lead">
            <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">About</h2>
            <dl class="mt-4 grid gap-4 text-[13.5px]">
                @foreach ([['phone', 'Phone', $lead->phone, true], ['mail', 'Email', $lead->email, false], ['building', 'Company', $lead->company, false], ['pin', 'Country', $lead->country ? \App\Support\Countries::all()[strtoupper($lead->country)] ?? $lead->country : null, false], ['clock', 'Received', $lead->received_at?->format('j M Y, H:i'), false], ['user', 'Owner', $lead->owner?->name, false]] as [$icon, $label, $value, $mono])
                    <div class="flex items-start gap-3">
                        <svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0 text-ink-3" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $ic[$icon] }}"/></svg>
                        <div class="min-w-0 flex-1">
                            <dt class="text-[12px] text-ink-3">{{ $label }}</dt>
                            <dd class="truncate {{ $mono ? 'clock' : '' }} {{ $value ? '' : 'text-ink-3' }}">{{ $value ?: 'Not on file' }}</dd>
                        </div>
                    </div>
                @endforeach
            </dl>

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
