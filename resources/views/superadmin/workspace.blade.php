@extends('layouts.superadmin')
@section('title', $workspace->name)

@section('content')
<p class="text-[13px]"><a href="{{ route('superadmin.workspaces') }}" class="underline">← Companies</a></p>
<div class="mt-2 flex flex-wrap items-center gap-3">
    <h1 class="text-[24px] font-semibold tracking-tight">{{ $workspace->name }}</h1>
    <span class="rounded-full border border-line px-2.5 py-0.5 text-[12.5px]">{{ config("plans.plans.{$workspace->plan}.name") ?? $workspace->plan }}</span>
    @if($workspace->status === 'suspended')<span class="rounded-full bg-late-soft px-2.5 py-0.5 text-[12.5px] text-late">Suspended</span>@else<span class="rounded-full bg-ok-soft px-2.5 py-0.5 text-[12.5px] text-ok">Active</span>@endif
    @if($workspace->isReadOnly())<span class="rounded-full bg-warn-soft px-2.5 py-0.5 text-[12.5px] text-warn">Read-only</span>@endif
</div>
<p class="mt-1 text-[13.5px] text-ink-3">Created {{ $workspace->created_at?->format('j M Y') }} · {{ number_format($leads_total) }} enquiries received
    @if($workspace->trial_ends_at) · trial ends {{ $workspace->trial_ends_at->format('j M Y') }} @endif
    @if($subscription?->current_period_ends_at) · paid until {{ $subscription->current_period_ends_at->format('j M Y') }} @endif</p>

<div class="mt-6 grid gap-5 lg:grid-cols-[1fr_340px]">
    <div>
        <h2 class="text-[16px] font-semibold">People <span class="text-ink-3">{{ $members->where('status', 'active')->count() }}</span></h2>
        <div class="mt-3 overflow-x-auto rounded-2xl border border-line bg-surface">
            <table class="w-full min-w-[520px] text-start text-[13.5px]">
                <thead class="border-b border-line text-[12px] uppercase tracking-wide text-ink-3"><tr><th class="px-4 py-2.5 font-medium">Name</th><th class="px-4 py-2.5 font-medium">Email</th><th class="px-4 py-2.5 font-medium">Role</th><th class="px-4 py-2.5 font-medium">Two-factor</th></tr></thead>
                <tbody>
                @foreach ($members as $m)
                    <tr class="border-t border-line @if($m->status !== 'active') text-ink-3 @endif">
                        <td class="px-4 py-2.5">{{ $m->name }} @if($m->status !== 'active')(removed)@endif</td>
                        <td class="px-4 py-2.5">{{ $m->email }} @if(! $m->email_verified_at)<span class="text-warn">not verified</span>@endif</td>
                        <td class="px-4 py-2.5">{{ \App\Support\Roles::label($m->role) }}</td>
                        <td class="px-4 py-2.5">{{ $m->two_factor_confirmed_at ? 'On' : 'Off' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <h2 class="mt-7 text-[16px] font-semibold">Plan and usage</h2>
        <div class="mt-3 grid gap-2 sm:grid-cols-2">
            @foreach ($usage as $u)
                <div class="rounded-xl border border-line bg-surface px-4 py-3 text-[13.5px]">{{ $u['label'] }}<b class="float-end">{{ number_format($u['used']) }} / {{ $u['limit'] === null ? 'no limit' : number_format($u['limit']) }}</b></div>
            @endforeach
        </div>

        <h2 class="mt-7 text-[16px] font-semibold">Platform and billing history</h2>
        <ul class="mt-3 space-y-1.5 text-[13.5px]">
            @forelse ($actions as $a)
                <li><span class="text-ink-3">{{ $a->created_at?->format('j M Y H:i') }}</span> · {{ \App\Models\AuditLog::label($a->action) }} @if(! empty($a->meta['reason'])) <span class="text-ink-2">({{ $a->meta['reason'] }})</span>@endif @if(! empty($a->meta['plan'])) <span class="text-ink-2">({{ $a->meta['plan'] }}, {{ $a->meta['days'] ?? '?' }} days)</span>@endif</li>
            @empty
                <li class="text-ink-3">Nothing yet.</li>
            @endforelse
        </ul>
    </div>

    <aside class="space-y-4">
        <form method="post" action="{{ route('superadmin.grant', $workspace->uuid) }}" class="rounded-2xl border border-line bg-surface p-5">
            @csrf
            <h2 class="text-[15px] font-semibold">Give a plan</h2>
            <p class="mt-1 text-[12.5px] text-ink-3">For example after an invoice is paid. It ends by itself.</p>
            <label class="mt-3 block text-[13px]">Plan<select name="plan" class="mt-1 w-full rounded-xl border border-line bg-surface px-3 py-2">@foreach($grantable as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
            <label class="mt-3 block text-[13px]">Days<input type="number" name="days" min="1" max="3660" value="30" class="mt-1 w-full rounded-xl border border-line bg-surface px-3 py-2"></label>
            <button type="submit" class="mt-4 w-full rounded-xl bg-ink px-4 py-2 text-[14px] font-medium text-canvas">Give plan</button>
        </form>

        @if ($workspace->status === 'suspended')
            <form method="post" action="{{ route('superadmin.activate', $workspace->uuid) }}" class="rounded-2xl border border-line bg-surface p-5">
                @csrf
                <h2 class="text-[15px] font-semibold">Switch back on</h2>
                <button type="submit" class="mt-3 w-full rounded-xl bg-ink px-4 py-2 text-[14px] font-medium text-canvas">Reactivate</button>
            </form>
        @else
            <form method="post" action="{{ route('superadmin.suspend', $workspace->uuid) }}" class="rounded-2xl border border-line bg-surface p-5">
                @csrf
                <h2 class="text-[15px] font-semibold">Suspend</h2>
                <p class="mt-1 text-[12.5px] text-ink-3">Nobody in the company can open it, and its API tokens and forms stop. Nothing is deleted.</p>
                <label class="mt-3 block text-[13px]">Reason (the owner can read it)<input type="text" name="reason" maxlength="200" required class="mt-1 w-full rounded-xl border border-line bg-surface px-3 py-2"></label>
                <button type="submit" class="mt-4 w-full rounded-xl border border-late px-4 py-2 text-[14px] font-medium text-late">Suspend company</button>
            </form>
        @endif
    </aside>
</div>
@endsection
