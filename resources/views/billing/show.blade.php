@extends('layouts.shell')
@section('title', __('Plan and usage'))

@php
    $state = $workspace->isReadOnly() ? ['Read-only', 'bg-late-soft text-late'] : ($workspace->isTrialing() ? ['Trial', 'bg-warn-soft text-warn'] : ['Active', 'bg-ok-soft text-ok']);
    $btn = 'inline-flex h-9 items-center rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 transition hover:bg-surface-3';
    $limitLabels = config('plans.limit_labels');
@endphp

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('Plan and usage') }}</h1>
        <p class="mt-1 text-[14px] text-ink-2">{{ __('Your plan, what it allows, and how much of it you have used.') }}</p>
    </header>

    <div class="flex shrink-0 flex-col border-t border-line lg:flex-row">
        <section class="min-w-0 flex-1 px-5 py-6 md:px-8" aria-label="{{ __('Current plan') }}">
            <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Current plan') }}</h2>
            <div class="mt-3 flex items-center gap-3"><span class="text-[24px] font-semibold tracking-tight">{{ $plan['name'] }}</span><span class="rounded-full px-2.5 py-1 text-[12.5px] font-medium {{ $state[1] }}">{{ $state[0] }}</span></div>
            <div class="mt-3 grid max-w-xl gap-2.5 text-[14px] text-ink-2">
                @if ($workspace->isTrialing())
                    <p>@if ($workspace->trialExpired())The trial ended {{ $workspace->trial_ends_at->diffForHumans() }}.@else{{ $workspace->trialDaysLeft() }} {{ $workspace->trialDaysLeft() === 1 ? 'day' : 'days' }} left; it ends {{ $workspace->trial_ends_at->format('j M Y') }}.@endif No card is on file and nothing will be charged.</p>
                @elseif ($workspace->subscription)
                    @if ($workspace->subscription->billing_interval)<p>Billed {{ $workspace->subscription->billing_interval === 'year' ? 'yearly' : 'monthly' }}.</p>@endif
                    <p>Paid period {{ $workspace->subscription->status === 'active' ? 'ends' : 'ended' }} {{ $workspace->subscription->current_period_ends_at?->format('j M Y') ?? 'with no end date' }}.</p>
                @endif
                @if ($workspace->subscription?->status === 'past_due')<p class="rounded-xl bg-late-soft px-4 py-3 text-late" role="alert"><b>{{ __('The last payment did not go through.') }}</b> Your plan stays on until the paid period ends. Use "Manage billing" to update the card.</p>@endif
                @if ($workspace->subscription?->canceled_at && $workspace->subscription->status !== 'expired')<p>Renewal is switched off. The plan ends {{ $workspace->subscription->current_period_ends_at?->format('j M Y') ?? 'at the end of the period' }}.</p>@endif
                @if ($canManage)
                    <form method="post" action="{{ route('billing.portal') }}" class="flex flex-wrap items-center gap-3">@csrf<button type="submit" class="{{ $btn }}">{{ __('Manage billing') }}</button><span class="text-[12.5px] text-ink-3">Card, invoices and cancelling are on {{ ucfirst($providerName) }}'s own page.</span></form>
                @endif
                <p class="text-[12.5px] text-ink-3">@if ($canCheckout)You can change plan below. Card details are typed on {{ ucfirst($providerName) }}'s page and never reach HizFlow.@else Online payment is not available yet. To move to a paid plan, <a href="{{ route('site.contact', ['interest' => 'paid_plans']) }}" class="text-accent hover:underline">contact us</a>; the plan is switched on for you once arranged. Nothing is ever charged without your explicit agreement.@endif</p>
            </div>
        </section>

        <section class="w-full shrink-0 border-t border-line px-5 py-6 lg:w-[420px] lg:border-s lg:border-t-0 lg:px-6" aria-label="{{ __('Usage') }}">
            <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Usage') }}</h2>
            <p class="mt-1 text-[12.5px] text-ink-3">{{ __('Limits are enforced by the system, not just shown here.') }}</p>
            <div class="mt-4 grid gap-4">
                @foreach ($usage as $row)
                    @php($pct = (int) ($row['percent'] ?? 0))
                    <div>
                        <div class="flex justify-between text-[13px]"><span>{{ $row['label'] }}</span><span class="clock text-ink-2">{{ number_format($row['usage']) }} / {{ $row['limit'] === null ? 'no limit' : number_format($row['limit']) }}</span></div>
                        {{-- A bar only makes sense against a limit; with no limit the figure above says everything. --}}
                        @if ($row['limit'] !== null)
                            <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-surface-3" role="progressbar" aria-label="{{ $row['label'] }}" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><div class="h-full rounded-full {{ $pct >= 100 ? 'bg-late' : ($pct >= 80 ? 'bg-warn' : 'bg-accent') }}" style="width: {{ min(100, $pct) }}%"></div></div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    <section class="shrink-0 border-t border-line px-5 py-6 md:px-8" aria-label="{{ __('Plans') }}">
        <h2 class="text-[12px] font-medium uppercase tracking-[.08em] text-ink-3">{{ __('Plans') }}</h2>
        <p class="mt-1 text-[12.5px] text-ink-3">{{ $canCheckout ? 'A plan with the Choose button can be bought online.' : 'Starter and Growth cannot be bought online'.($interval === 'year' ? ' yearly' : '').' yet. Contact us to arrange a plan. Prices shown are drafts.' }}</p>
        <nav class="mt-4 inline-flex rounded-xl border border-line p-1 text-[13px] font-medium" aria-label="{{ __('Billing period') }}">
            @foreach (['month' => 'Monthly', 'year' => 'Yearly'] as $k => $label)
                <a href="{{ route('billing.show', $k === 'year' ? ['billing' => 'year'] : []) }}" @if ($interval === $k) aria-current="true" @endif class="inline-flex h-9 items-center rounded-lg px-4 transition {{ $interval === $k ? 'bg-accent-soft text-ink' : 'text-ink-3 hover:text-ink' }}">{{ $label }}@if ($k === 'year')<span class="ms-2 text-[12px] font-normal text-ok">{{ __('2 months free') }}</span>@endif</a>
            @endforeach
        </nav>
        <div class="mt-4 overflow-x-auto overflow-y-hidden rounded-2xl border border-line">
            <table class="w-full min-w-[900px] text-[13.5px]">
                <thead><tr class="border-b border-line bg-surface-2 text-start text-[12px] uppercase tracking-wide text-ink-3"><th class="px-4 py-2.5 text-start font-medium">{{ __('Plan') }}</th><th class="px-4 py-2.5 text-end font-medium">{{ __('Price') }}</th>@foreach ($limitLabels as $label)<th class="px-4 py-2.5 text-end font-medium">{{ \Illuminate\Support\Str::before($label, ' (') }}</th>@endforeach @foreach ($featureLabels as $label)<th class="px-4 py-2.5 text-end font-medium">{{ $label }}</th>@endforeach<th class="px-4 py-2.5"></th></tr></thead>
                <tbody>
                @foreach ($plans as $key => $p)
                    <tr class="border-b border-line last:border-0 {{ $workspace->plan === $key ? 'bg-accent-soft/40' : '' }}">
                        <td class="px-4 py-3"><span class="font-semibold">{{ $p['name'] }}</span> @if ($p['draft'])<span class="ms-1 rounded-md bg-surface-3 px-1.5 py-0.5 text-[12px] text-ink-2">{{ __('draft') }}</span>@endif @if ($workspace->plan === $key)<span class="ms-1 rounded-md bg-ok-soft px-1.5 py-0.5 text-[12px] font-medium text-ok">{{ __('Your plan') }}</span>@endif</td>
                        <td class="clock px-4 py-3 text-end">@if (isset($p['price']))${{ number_format($p['price'][$interval]) }} <span class="text-ink-3">/ {{ $interval === 'year' ? 'year' : 'month' }}</span>@else<span class="text-ink-3">{{ __('Free') }}</span>@endif</td>
                        @foreach (array_keys($limitLabels) as $limitKey)<td class="clock px-4 py-3 text-end">{{ ($p['limits'][$limitKey] ?? null) === null ? 'No limit' : number_format($p['limits'][$limitKey]) }}</td>@endforeach
                        @foreach (array_keys($featureLabels) as $featureKey)<td class="px-4 py-3 text-end">@if ($p['features'][$featureKey] ?? false)<span class="text-ok" aria-label="{{ __('Included') }}">{{ __('Included') }}</span>@else<span class="text-ink-3" aria-label="{{ __('Not included') }}">{{ __('Not included') }}</span>@endif</td>@endforeach
                        <td class="whitespace-nowrap px-4 py-3 text-end">
                            @if ($key !== 'trial' && ($canBuy[$key] ?? false))
                                <form method="post" action="{{ route('billing.checkout', $key) }}">@csrf<input type="hidden" name="billing" value="{{ $interval }}"><button type="submit" class="{{ $btn }}">{{ __('Choose') }}</button></form>
                            @elseif ($key !== 'trial')
                                <a class="{{ $btn }}" href="{{ route('site.contact', ['interest' => 'paid_plans']) }}">Ask about this plan</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
