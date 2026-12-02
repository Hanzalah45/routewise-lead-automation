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

<h2 class="mt-8 text-[16px] font-semibold">Companies by plan</h2>
<div class="mt-3 flex flex-wrap gap-2">
    @forelse ($stats['by_plan'] as $plan => $count)
        <a href="{{ route('superadmin.workspaces', ['plan' => $plan]) }}" class="rounded-full border border-line bg-surface px-3 py-1.5 text-[13.5px]">{{ config("plans.plans.{$plan}.name") ?? $plan }} <b>{{ $count }}</b></a>
    @empty
        <p class="text-ink-3">No companies yet.</p>
    @endforelse
</div>

<div class="mt-8 flex items-center justify-between"><h2 class="text-[16px] font-semibold">Newest companies</h2><a href="{{ route('superadmin.workspaces') }}" class="text-[13.5px] underline">See all</a></div>
@include('superadmin._workspace-table', ['rows' => $latest->items()])
@endsection
