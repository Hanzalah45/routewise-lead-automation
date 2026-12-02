@extends('layouts.superadmin')
@section('title', 'Overview')

@section('content')
<h1 class="text-[24px] font-semibold tracking-tight">Overview</h1>
<div class="mt-5 grid grid-cols-2 gap-3 md:grid-cols-4">
    @foreach ([
        ['Companies', $stats['workspaces'], $stats['new_workspaces_30_days'].' new in 30 days'],
        ['Active', $stats['active_workspaces'], $stats['suspended_workspaces'].' suspended'],
        ['People', $stats['users'], $stats['verified_users'].' verified'],
        ['Enquiries (30 days)', number_format($stats['leads_30_days']), number_format($stats['leads_total']).' in total'],
    ] as [$label, $value, $note])
        <div class="rounded-2xl border border-line bg-surface p-5">
            <p class="text-[12.5px] uppercase tracking-wide text-ink-3">{{ $label }}</p>
            <p class="mt-2 text-[30px] font-semibold tracking-tight">{{ $value }}</p>
            <p class="mt-1 text-[12.5px] text-ink-3">{{ $note }}</p>
        </div>
    @endforeach
</div>

@php($card = 'rounded-2xl border border-line bg-surface p-5')
<div class="mt-5 grid gap-4 lg:grid-cols-2">
    <section class="{{ $card }} lg:col-span-2">
        <h2 class="text-[16px] font-semibold">Enquiries across all companies</h2>
        <p class="mb-4 text-[12.5px] text-ink-3">Per day, last 30 days (UTC)</p>
        <x-chart.columns :labels="$charts['days']" summary="Enquiries received per day across all companies, last 30 days" empty="No enquiries in these 30 days."
            :series="[['name' => 'Enquiries', 'color' => 'bg-chart-1', 'values' => $charts['enquiries']]]"/>
    </section>
    <section class="{{ $card }}">
        <h2 class="text-[16px] font-semibold">Growth</h2>
        <p class="mb-4 text-[12.5px] text-ink-3">New companies and people per week, last 12 weeks</p>
        <x-chart.columns :labels="$charts['weeks']" column="Week of" summary="New companies and new people per week, last 12 weeks" empty="Nobody new yet."
            :series="[['name' => 'Companies', 'color' => 'bg-chart-1', 'values' => $charts['new_companies']], ['name' => 'People', 'color' => 'bg-chart-3', 'values' => $charts['new_people']]]"/>
    </section>
    <section class="{{ $card }}">
        <h2 class="text-[16px] font-semibold">Sign-ins</h2>
        <p class="mb-4 text-[12.5px] text-ink-3">Per day, last 30 days (UTC)</p>
        <x-chart.columns :labels="$charts['days']" summary="Sign-ins per day, last 30 days" empty="No sign-ins in these 30 days."
            :series="[['name' => 'Sign-ins', 'color' => 'bg-chart-2', 'values' => $charts['sign_ins']]]"/>
    </section>
    <section class="{{ $card }}">
        <h2 class="text-[16px] font-semibold">Busiest companies</h2>
        <p class="mb-4 text-[12.5px] text-ink-3">Enquiries in the last 30 days (a count only, never their content)</p>
        <x-chart.bars :rows="$charts['busiest']" empty="No enquiries yet."/>
    </section>
    <section class="{{ $card }}">
        <h2 class="text-[16px] font-semibold">Companies by plan</h2>
        <p class="mb-4 text-[12.5px] text-ink-3">Choose a plan to see its companies</p>
        <x-chart.bars :rows="$charts['plans']" color="bg-chart-3" empty="No companies yet."/>
        <h2 class="mt-7 text-[16px] font-semibold">Owners and admins</h2>
        <p class="mb-4 text-[12.5px] text-ink-3">Two-factor sign-in · {{ $charts['tokens'] }} API {{ $charts['tokens'] === 1 ? 'token' : 'tokens' }} in use</p>
        <x-chart.bars :rows="[['label' => 'Two-factor on', 'value' => $charts['security']['on'], 'color' => 'bg-ok'], ['label' => 'Two-factor off', 'value' => $charts['security']['off'], 'color' => 'bg-warn']]"/>
    </section>
</div>

<div class="mt-8 flex items-center justify-between"><h2 class="text-[16px] font-semibold">Newest companies</h2><a href="{{ route('superadmin.workspaces') }}" class="text-[13.5px] underline">See all</a></div>
@include('superadmin._workspace-table', ['rows' => $latest->items()])
@endsection
