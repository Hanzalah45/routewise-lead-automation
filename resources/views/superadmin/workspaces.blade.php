@extends('layouts.superadmin')
@section('title', 'Companies')

@section('content')
<h1 class="text-[24px] font-semibold tracking-tight">Companies <span class="text-ink-3">{{ $page->total() }}</span></h1>
<form method="get" class="mt-4 flex flex-wrap gap-2">
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Company, person or email" aria-label="Search" class="w-72 rounded-xl border border-line bg-surface px-3 py-2 text-[14px]">
    <select name="plan" aria-label="Plan" class="rounded-xl border border-line bg-surface px-3 py-2 text-[14px]"><option value="">Any plan</option>@foreach($plans as $p)<option value="{{ $p }}" @selected(($filters['plan'] ?? '') === $p)>{{ config("plans.plans.{$p}.name") ?? $p }}</option>@endforeach</select>
    <select name="status" aria-label="Status" class="rounded-xl border border-line bg-surface px-3 py-2 text-[14px]"><option value="">Any status</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option><option value="suspended" @selected(($filters['status'] ?? '') === 'suspended')>Suspended</option></select>
    <button type="submit" class="rounded-xl bg-ink px-4 py-2 text-[14px] font-medium text-canvas">Search</button>
</form>
@include('superadmin._workspace-table', ['rows' => $page->items()])
<div class="mt-4">{{ $page->links() }}</div>
@endsection
