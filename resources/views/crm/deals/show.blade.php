@extends('layouts.shell')
@section('title', $deal->name)

@php
    $canAct = auth()->user()->canAct();
    $btn = 'inline-flex h-10 items-center rounded-xl px-3 text-[13.5px] font-medium text-ink-2 transition hover:bg-surface-3';
    $statusClass = ['won' => 'bg-ok-soft text-ok', 'lost' => 'bg-late-soft text-late', 'open' => 'bg-accent-soft text-accent'][$deal->status] ?? 'bg-surface-3 text-ink-2';
    $field = 'h-10 w-full rounded-lg border border-line bg-surface px-3 text-[14px] outline-none transition focus:border-accent';
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <div class="flex h-[52px] shrink-0 items-center gap-2 px-5 text-[13px] md:px-8">
        <a href="{{ route('deals.focus') }}" class="text-ink-3 transition hover:text-ink">{{ __('Pipeline') }}</a>
        <span class="text-ink-3">/</span>
        <span class="truncate font-medium">{{ $deal->name }}</span>
    </div>

    <header class="flex flex-wrap items-start justify-between gap-x-8 gap-y-4 border-t border-line px-5 pt-7 pb-6 md:px-8">
        <div class="min-w-0">
            <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em] md:text-[32px] md:leading-[38px]">{{ $deal->name }}</h1>
            <div class="mt-3 flex flex-wrap items-center gap-2 text-[13px]">
                <span class="rounded-full px-2.5 py-1 font-medium {{ $statusClass }}">{{ ucfirst($deal->status) }}</span>
                <span class="rounded-full border border-line px-2.5 py-1 text-ink-2">{{ $deal->stage->name }} · {{ $deal->stage->probability }}%</span>
                @if ($deal->amount_cents !== null)<span class="text-[20px] font-semibold tracking-tight">{{ \App\Support\Money::format($deal->amount_cents, $deal->currency) }}</span>@endif
                <span class="rounded-full border border-line px-2.5 py-1 text-ink-2">{{ $deal->amount_cents === null ? 'Amount not set' : $deal->amountLabel() }}</span>
            </div>
        </div>
        @if ($canAct)
        <div class="flex flex-wrap items-center gap-1">
            <a href="{{ route('deals.edit', $deal) }}" class="{{ $btn }}">{{ __('Edit') }}</a>
            @if (app(\App\Support\RecordVisibility::class)->canDelete($deal))<x-ui.confirm-delete :action="route('deals.destroy', $deal)" message="{{ __('This deal and its notes, tasks and amount history will move to the trash. You can bring it back for 30 days.') }}"/>@endif
        </div>
        @endif
    </header>

    <div class="flex min-h-0 flex-1 flex-col border-t border-line lg:flex-row">
        <div class="min-w-0 flex-1 px-5 py-6 md:px-8"><div class="max-w-2xl">@include('crm.partials.activities', ['subject' => $deal, 'action' => route('deals.activities.store', $deal)])</div></div>

        <aside class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[340px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('About this deal') }}">
            @include('crm.partials.tags', ['record' => $deal, 'routeBase' => 'deals'])
            @include('crm.partials.details', ['record' => $deal, 'routeBase' => 'deals', 'action' => route('deals.details', $deal)])
            @if ($canAct)
            <form method="post" action="{{ route('deals.move', $deal) }}" novalidate class="mb-8 grid gap-2.5">
                @csrf
                <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Move to stage') }}</h2>
                <label for="stage_id" class="sr-only">{{ __('Stage') }}</label>
                <select id="stage_id" name="stage_id" class="{{ $field }}">@foreach ($deal->pipeline->stages as $s)<option value="{{ $s->id }}" @selected($s->id === $deal->stage_id)>{{ $s->name }}</option>@endforeach</select>
                <label for="lost_reason" class="sr-only">{{ __('Reason, if lost') }}</label>
                <input id="lost_reason" name="lost_reason" maxlength="190" value="{{ old('lost_reason', $deal->lost_reason) }}" placeholder="Reason, if lost (optional)" class="{{ $field }} placeholder:text-ink-3">
                <button type="submit" class="h-10 rounded-lg border border-line-strong text-[14px] font-medium text-ink-2 transition hover:bg-surface-3">{{ __('Move') }}</button>
            </form>
            @endif

            <h2 class="text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('About') }}</h2>
            <dl class="mt-4 grid gap-4 text-[13.5px]">
                <div><dt class="text-[12px] text-ink-3">{{ __('Expected close') }}</dt><dd>{{ $deal->expected_close_on?->format('j M Y') ?? 'Not set' }}</dd></div>
                <div><dt class="text-[12px] text-ink-3">{{ __('Contact') }}</dt><dd>@if ($deal->contact)<a href="{{ route('contacts.show', $deal->contact) }}" class="text-accent hover:underline">{{ $deal->contact->fullName() }}</a>@else<span class="text-ink-3">{{ __('Not on file') }}</span>@endif</dd></div>
                <div><dt class="text-[12px] text-ink-3">{{ __('Company') }}</dt><dd>@if ($deal->company)<a href="{{ route('companies.show', $deal->company) }}" class="text-accent hover:underline">{{ $deal->company->name }}</a>@else<span class="text-ink-3">{{ __('Not on file') }}</span>@endif</dd></div>
                <div><dt class="text-[12px] text-ink-3">{{ __('Owner') }}</dt><dd class="{{ $deal->owner ? '' : 'text-ink-3' }}">{{ $deal->owner?->name ?? 'Unassigned' }}</dd></div>
                @if ($deal->amount_cents !== null)
                    <div><dt class="text-[12px] text-ink-3">{{ __('Amount entered') }}</dt><dd class="text-ink-2">
                        @if ($deal->amount_source === 'unknown')Recorded before amounts were tracked, so who entered it is not known.
                        @else Set by {{ $amountSetBy ?? 'a former team member' }}@if ($deal->amount_set_at) on {{ app(\App\Support\WorkspaceTime::class)->show($deal->amount_set_at, 'j M Y, H:i') }}@endif.
                        @endif
                    </dd></div>
                @endif
                @if ($deal->closed_at)<div><dt class="text-[12px] text-ink-3">{{ __('Closed') }}</dt><dd>{{ app(\App\Support\WorkspaceTime::class)->show($deal->closed_at, 'j M Y, H:i') }}</dd></div>@endif
                @if ($deal->lost_reason)<div><dt class="text-[12px] text-ink-3">{{ __('Lost because') }}</dt><dd>{{ $deal->lost_reason }}</dd></div>@endif
            </dl>

            @if ($changes->isNotEmpty())
            <h2 class="mt-8 text-[11.5px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Amount history') }}</h2>
            <ul class="mt-3 grid gap-3 text-[13px] text-ink-2">
                @foreach ($changes as $c)
                    <li>{{ app(\App\Support\WorkspaceTime::class)->show($c->created_at, 'j M Y, H:i') }}: {{ $c->user?->name ?? 'System' }} changed the amount from
                        <b class="font-medium text-ink">{{ \App\Support\Money::format($c->old_amount_cents, $c->old_currency ?? $deal->currency) }}@if ($c->old_status) ({{ $c->old_status }})@endif</b> to
                        <b class="font-medium text-ink">{{ \App\Support\Money::format($c->new_amount_cents, $c->new_currency ?? $deal->currency) }}@if ($c->new_status) ({{ $c->new_status }})@endif</b>.</li>
                @endforeach
            </ul>
            @endif
        </aside>
    </div>
</div>
@endsection
