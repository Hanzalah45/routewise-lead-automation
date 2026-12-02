@extends('layouts.superadmin')
@section('title', 'Admins')

@section('content')
<h1 class="text-[24px] font-semibold tracking-tight">Owners and admins <span class="text-ink-3">{{ $page->total() }}</span></h1>
<form method="get" class="mt-4 flex gap-2">
    <input type="search" name="q" value="{{ $q }}" placeholder="Name, email or company" aria-label="Search" class="w-72 rounded-xl border border-line bg-surface px-3 py-2 text-[14px]">
    <button type="submit" class="rounded-xl bg-ink px-4 py-2 text-[14px] font-medium text-canvas">Search</button>
</form>
<div class="mt-4 overflow-x-auto rounded-2xl border border-line bg-surface">
    <table class="w-full min-w-[760px] text-start text-[13.5px]">
        <thead class="border-b border-line text-[12px] uppercase tracking-wide text-ink-3"><tr><th class="px-4 py-3 font-medium">Person</th><th class="px-4 py-3 font-medium">Company</th><th class="px-4 py-3 font-medium">Role</th><th class="px-4 py-3 font-medium">Two-factor</th><th class="px-4 py-3 font-medium">Last sign-in</th></tr></thead>
        <tbody>
        @forelse ($page->items() as $a)
            <tr class="border-t border-line">
                <td class="px-4 py-3"><span class="font-medium">{{ $a->name }}</span><br><span class="text-ink-3">{{ $a->email }}</span></td>
                <td class="px-4 py-3"><a href="{{ route('superadmin.workspace', $a->workspace_uuid) }}" class="underline">{{ $a->workspace_name }}</a> @if($a->workspace_status === 'suspended')<span class="text-late">suspended</span>@endif</td>
                <td class="px-4 py-3">{{ \App\Support\Roles::label($a->role) }}</td>
                <td class="px-4 py-3">{{ $a->two_factor_confirmed_at ? 'On' : 'Off' }}</td>
                <td class="px-4 py-3">{{ $a->last_sign_in_at ? \Illuminate\Support\Carbon::parse($a->last_sign_in_at)->diffForHumans() : 'Never recorded' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="px-4 py-6 text-center text-ink-3">Nobody matches.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $page->links() }}</div>
@endsection
