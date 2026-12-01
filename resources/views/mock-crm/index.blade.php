@extends('layouts.shell')
@section('title', __('Mock CRM'))

@php
    $h = 'text-[12px] font-medium uppercase tracking-[.08em] text-ink-3';
    $field = 'h-10 w-full rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition focus:border-accent';
    $th = 'px-3 py-2 text-start text-[12px] font-medium uppercase tracking-wide text-ink-3';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Mock CRM') }}</h1>
        <p class="mt-1 max-w-2xl text-[14px] text-ink-2">{{ __('A sandbox used for demos and tests. Real leads go to HizFlow\'s own CRM.') }}</p>
    </header>

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <section class="min-w-0 flex-1 px-5 py-6 md:px-8" aria-label="{{ __('Failure simulator') }}">
            <div class="flex flex-wrap items-center gap-3"><h2 class="{{ $h }}">{{ __('Failure simulator') }}</h2>
                @if ($mode === 'ok')<span class="rounded-full bg-ok-soft px-2.5 py-1 text-[12.5px] font-medium text-ok">{{ __('Healthy') }}</span>@else<span class="rounded-full bg-late-soft px-2.5 py-1 text-[12.5px] font-medium text-late">Failing: {{ str_replace('_', ' ', $mode) }} · {{ $remaining < 0 ? 'until reset' : $remaining.' left' }}</span>@endif</div>
            <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Make the CRM misbehave to watch retries, backoff and the Needs attention state.') }}</p>
            <form method="post" action="{{ route('mock-crm.update') }}" novalidate class="mt-4 grid max-w-md gap-4">
                @csrf @method('PUT')
                <div><label class="mb-1.5 block text-[13px] font-medium text-ink-2" for="mode">{{ __('Answer with') }}</label>
                    <select class="{{ $field }}" name="mode" id="mode">
                        <option value="rate_limited" @selected($mode === 'rate_limited')>{{ __('429 Too Many Requests (retry later)') }}</option>
                        <option value="down" @selected($mode === 'down')>{{ __('503 Service Unavailable (retry later)') }}</option>
                        <option value="reject" @selected($mode === 'reject')>{{ __('422 Rejected (permanent, no retry)') }}</option>
                        <option value="ok" @selected($mode === 'ok')>{{ __('Healthy (clear any failure)') }}</option>
                    </select></div>
                <x-ui.f-input name="count" label="{{ __('How many requests should fail') }}" type="number" min="1" max="50" step="1" inputmode="numeric" value="1" hint="{{ __('1 to 50. Ignored when you choose Healthy or tick Fail until I reset it.') }}"/>
                <label class="flex cursor-pointer items-center gap-2.5 text-[14px]"><input type="checkbox" name="until_reset" value="1" id="until" class="size-4 accent-[var(--accent)]">{{ __('Fail until I reset it') }}</label>
                <div><button type="submit" class="h-10 rounded-xl bg-accent px-5 text-[13.5px] font-medium text-accent-ink transition hover:opacity-90 active:scale-[.98]">{{ __('Apply') }}</button></div>
            </form>
            <p class="mt-4 max-w-xl text-[12.5px] text-ink-3">{{ __('Then send a test lead from') }} <a href="{{ route('sources.index') }}" class="text-accent hover:underline">{{ __('Sources') }}</a>{{ __('. A failing CRM never loses a lead: it is stored first and retried (30 s, 2 min, 10 min, 30 min) before it moves to Needs attention.') }}</p>
        </section>

        <section class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[480px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('API') }}">
            <h2 class="{{ $h }}">{{ __('API') }}</h2>
            <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Bearer token auth. The pipeline calls it in-process; the same endpoints answer over HTTP.') }}</p>
            <dl class="mt-4 grid grid-cols-3 gap-3">
                @foreach ([['Contacts', $totals['contacts']], ['Deals', $totals['deals']], ['API calls', $totals['requests']]] as [$k, $v])<div class="rounded-xl border border-line px-3 py-2"><dt class="text-[12px] text-ink-3">{{ $k }}</dt><dd class="clock text-[20px] font-semibold">{{ number_format($v) }}</dd></div>@endforeach
            </dl>
            <pre class="mt-4 overflow-x-auto rounded-xl bg-surface-2 p-4 text-[12.5px] leading-5 text-ink-2" tabindex="0">Base URL   {{ $endpoint }}
Auth       Authorization: Bearer {{ $token ?? '(platform token, not shown for customer workspaces)' }}
Workspace  X-Routewise-Workspace: {{ $workspaceId }}

POST /contacts   upsert by email           201 | 200 | 422
GET  /contacts   ?email=                   200 | 404
POST /deals      Idempotency-Key required  201 | 200 | 422</pre>
        </section>
    </div>

    <div class="grid shrink-0 border-t border-line xl:grid-cols-3">
        <section class="min-w-0 xl:border-e xl:border-line" aria-label="{{ __('Recent API calls') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8">{{ __('Recent API calls') }}</h2>
            <ul role="list">
                @forelse ($requests as $r)
                    <li class="flex items-start justify-between gap-3 border-t border-line px-5 py-2.5 text-[13px] md:px-8"><span class="min-w-0"><span class="clock block break-all">{{ $r->method }} {{ $r->path }}</span><span class="block text-[12px] text-ink-3">{{ $r->created_at->diffForHumans() }}@if ($r->note) · {{ $r->note }}@endif</span></span><span class="clock shrink-0 rounded-full px-2 py-0.5 text-[12px] font-medium {{ $r->status < 300 ? 'bg-ok-soft text-ok' : ($r->status === 429 || $r->status >= 500 ? 'bg-warn-soft text-warn' : 'bg-late-soft text-late') }}" title="Answer code">{{ $r->status }}</span></li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('No calls yet.') }}</li>
                @endforelse
            </ul>
        </section>
        <section class="min-w-0 border-t border-line xl:border-e xl:border-line xl:border-t-0" aria-label="{{ __('Contacts') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8 xl:px-6">{{ __('Contacts') }}</h2>
            <ul role="list">
                @forelse ($contacts as $c)
                    <li class="flex items-start justify-between gap-3 border-t border-line px-5 py-2.5 text-[13px] md:px-8 xl:px-6"><span class="min-w-0"><span class="block truncate font-medium">{{ trim($c->first_name.' '.$c->last_name) ?: $c->email }}</span><span class="block break-all text-[12px] text-ink-3">{{ $c->email }} · <span class="clock">{{ $c->external_id }}</span></span></span><span class="clock shrink-0 text-ink-3" title="{{ __('Owner id in the mock CRM') }}">{{ $c->owner_id ?? 'Unassigned' }}</span></li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('No contacts yet.') }}</li>
                @endforelse
            </ul>
        </section>
        <section class="min-w-0 border-t border-line xl:border-t-0" aria-label="{{ __('Deals') }}">
            <h2 class="{{ $h }} px-5 pt-5 pb-2 md:px-8 xl:px-6">{{ __('Deals') }}</h2>
            <ul role="list">
                @forelse ($deals as $d)
                    <li class="flex items-start justify-between gap-3 border-t border-line px-5 py-2.5 text-[13px] md:px-8 xl:px-6"><span class="min-w-0"><span class="block truncate font-medium">{{ $d->name }}</span><span class="clock block break-all text-[12px] text-ink-3">{{ $d->external_id }} to {{ $d->contact_external_id }}</span></span><span class="shrink-0 rounded-full bg-surface-3 px-2 py-0.5 text-[12px] font-medium text-ink-2">{{ $d->stage }}</span></li>
                @empty
                    <li class="border-t border-line px-6 py-10 text-center text-[13.5px] text-ink-3">{{ __('No deals yet.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
@endsection
