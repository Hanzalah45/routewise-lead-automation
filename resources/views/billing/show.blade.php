@extends('layouts.app')
@section('title', 'Billing')

@section('content')
<x-page-head title="Billing" sub="Your plan, what it allows, and how much of it you have used."/>

<div class="row g-3">
    <div class="col-xl-5">
        <section class="panel mb-3">
            <div class="panel-head"><h2>Current plan</h2></div>
            <div class="panel-body">
                <div class="d-flex align-items-baseline gap-2 mb-2"><span class="fs-4 fw-semibold">{{ $plan['name'] }}</span>
                    @if($workspace->isReadOnly())<span class="tag bad">Read-only</span>@elseif($workspace->isTrialing())<span class="tag warn">Trial</span>@else<span class="tag ok">Active</span>@endif</div>
                @if($workspace->isTrialing())
                    <p class="mb-2">@if($workspace->trialExpired())The trial ended {{ $workspace->trial_ends_at->diffForHumans() }}.@else{{ $workspace->trialDaysLeft() }} day{{ $workspace->trialDaysLeft() === 1 ? '' : 's' }} left; it ends {{ $workspace->trial_ends_at->format('j M Y') }}.@endif No card is on file and nothing will be charged.</p>
                @elseif($workspace->subscription)
                    <p class="mb-2">Paid period {{ $workspace->subscription->status === 'active' ? 'ends' : 'ended' }} {{ $workspace->subscription->current_period_ends_at?->format('j M Y') ?? 'with no end date' }}.</p>
                @endif
                @if($workspace->subscription?->status === 'past_due')<div class="notice mb-2" role="alert"><b>The last payment did not go through.</b> Your plan stays on until the paid period ends. Use "Manage billing" to update the card.</div>@endif
                @if($workspace->subscription?->canceled_at && $workspace->subscription->status !== 'expired')<p class="mb-2">Renewal is switched off. The plan ends {{ $workspace->subscription->current_period_ends_at?->format('j M Y') ?? 'at the end of the period' }}.</p>@endif
                @if($canManage)<form method="post" action="{{ route('billing.portal') }}" class="mb-2">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">Manage billing</button><span class="fs-sm text-muted-2 ms-2">Card, invoices and cancelling are on {{ ucfirst($providerName) }}'s own page.</span></form>@endif
                <p class="fs-sm text-muted-2 mb-0">@if($canCheckout)You can change plan below. Card details are typed on {{ ucfirst($providerName) }}'s page and never reach Routewise.@else Online payment is not available yet. To move to a paid plan, <a href="{{ route('site.contact', ['interest' => 'paid_plans']) }}">contact us</a>; the plan is switched on for you once arranged. Nothing is ever charged without your explicit agreement.@endif</p>
            </div>
        </section>
    </div>
    <div class="col-xl-7">
        <section class="panel mb-3">
            <div class="panel-head"><h2>Usage</h2><span class="sub">Limits are enforced by the system, not just shown here.</span></div>
            <div class="panel-body d-grid gap-3">
                @foreach($usage as $row)
                    <div>
                        <div class="d-flex justify-content-between fs-sm mb-1"><span>{{ $row['label'] }}</span><span class="num">{{ number_format($row['usage']) }} / {{ $row['limit'] === null ? 'no limit' : number_format($row['limit']) }}</span></div>
                        <div class="cap {{ ($row['percent'] ?? 0) >= 100 ? 'full' : '' }}" role="progressbar" aria-label="{{ $row['label'] }}" aria-valuenow="{{ $row['percent'] ?? 0 }}" aria-valuemin="0" aria-valuemax="100"><i style="width: {{ $row['percent'] ?? 0 }}%"></i></div>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
</div>

<section class="panel panel-flush">
    <div class="panel-head"><h2>Plans</h2><span class="sub">Starter and Growth are drafts for planning. {{ $canCheckout ? 'A plan with the Buy button can be bought online.' : 'They cannot be bought online yet and have no published price.' }}</span></div>
    <div class="table-scroll">
        <table class="table table-clean align-middle">
            <thead><tr><th>Plan</th>@foreach(config('plans.limit_labels') as $label)<th class="text-end">{{ \Illuminate\Support\Str::before($label, ' (') }}</th>@endforeach<th></th></tr></thead>
            <tbody>
            @foreach($plans as $key => $p)
                <tr class="{{ $workspace->plan === $key ? 'table-active' : '' }}">
                    <td><b>{{ $p['name'] }}</b> @if($p['draft'])<span class="tag">draft</span>@endif @if($workspace->plan === $key)<span class="tag ok">your plan</span>@endif</td>
                    @foreach(array_keys(config('plans.limit_labels')) as $limitKey)<td class="text-end num">{{ ($p['limits'][$limitKey] ?? null) === null ? 'No limit' : number_format($p['limits'][$limitKey]) }}</td>@endforeach
                    <td class="text-end">
                        @if($key !== 'trial' && ($canBuy[$key] ?? false))
                            <form method="post" action="{{ route('billing.checkout', $key) }}">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">Choose</button></form>
                        @elseif($key !== 'trial')
                            <a class="btn btn-outline-secondary btn-sm" href="{{ route('site.contact', ['interest' => 'paid_plans']) }}">Ask about this plan</a>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@endsection
