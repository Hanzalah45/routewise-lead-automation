@extends('layouts.superadmin')
@section('title', 'API tokens')

@section('content')
<h1 class="text-[24px] font-semibold tracking-tight">Super admin API tokens</h1>
<p class="mt-1 text-[13.5px] text-ink-2">For the <code>/api/v1/admin</code> endpoints. See the <a href="{{ route('api-docs') }}" class="underline">API reference</a>.</p>
@if (session('new_token'))
    <div class="mt-4 rounded-2xl border border-line bg-surface p-4"><p class="text-[13px] text-ink-2">Your new token (shown only now):</p><code class="mt-1 block break-all text-[15px] font-semibold">{{ session('new_token') }}</code></div>
@endif
<form method="post" action="{{ route('superadmin.tokens.store') }}" class="mt-5 flex flex-wrap items-end gap-3 rounded-2xl border border-line bg-surface p-5">
    @csrf
    <label class="text-[13px]">Name<input type="text" name="name" maxlength="80" required class="mt-1 block w-64 rounded-xl border border-line bg-surface px-3 py-2"></label>
    <label class="text-[13px]">Lasts<select name="days" class="mt-1 block rounded-xl border border-line bg-surface px-3 py-2"><option value="30">30 days</option><option value="90">90 days</option><option value="365">1 year</option></select></label>
    <label class="flex items-center gap-2 pb-2 text-[13px]"><input type="checkbox" name="can_write" value="1"> May change things</label>
    <button type="submit" class="rounded-xl bg-ink px-4 py-2 text-[14px] font-medium text-canvas">Make token</button>
</form>
<div class="mt-4 overflow-x-auto rounded-2xl border border-line bg-surface">
    <table class="w-full min-w-[640px] text-start text-[13.5px]">
        <thead class="border-b border-line text-[12px] uppercase tracking-wide text-ink-3"><tr><th class="px-4 py-3 font-medium">Name</th><th class="px-4 py-3 font-medium">Starts with</th><th class="px-4 py-3 font-medium">Made by</th><th class="px-4 py-3 font-medium">May write</th><th class="px-4 py-3 font-medium">Ends</th><th class="px-4 py-3 font-medium">Last used</th><th class="px-4 py-3"></th></tr></thead>
        <tbody>
        @forelse ($tokens as $t)
            <tr class="border-t border-line">
                <td class="px-4 py-3">{{ $t->name }}</td><td class="px-4 py-3"><code>{{ $t->prefix }}…</code></td><td class="px-4 py-3">{{ $t->user?->email }}</td><td class="px-4 py-3">{{ $t->can_write ? 'Yes' : 'No' }}</td>
                <td class="px-4 py-3">{{ $t->expires_at?->format('j M Y') ?? 'Never' }}</td><td class="px-4 py-3">{{ $t->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                <td class="px-4 py-3 text-end"><form method="post" action="{{ route('superadmin.tokens.revoke', $t->id) }}">@csrf @method('delete')<button type="submit" class="text-late underline">Revoke</button></form></td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-4 py-6 text-center text-ink-3">No tokens.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
