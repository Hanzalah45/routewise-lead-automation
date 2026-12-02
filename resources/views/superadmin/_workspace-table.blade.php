<div class="mt-3 overflow-x-auto rounded-2xl border border-line bg-surface">
    <table class="w-full min-w-[760px] text-start text-[13.5px]">
        <thead class="border-b border-line text-[12px] uppercase tracking-wide text-ink-3">
            <tr><th class="px-4 py-3 font-medium">Company</th><th class="px-4 py-3 font-medium">Owners and admins</th><th class="px-4 py-3 font-medium">Plan</th><th class="px-4 py-3 text-end font-medium">People</th><th class="px-4 py-3 text-end font-medium">Enquiries</th><th class="px-4 py-3 font-medium">Last enquiry</th><th class="px-4 py-3 font-medium">Status</th></tr>
        </thead>
        <tbody>
        @forelse ($rows as $w)
            <tr class="border-t border-line align-top">
                <td class="px-4 py-3"><a href="{{ route('superadmin.workspace', $w->uuid) }}" class="font-medium underline">{{ $w->name }}</a><br><span class="text-[12px] text-ink-3">since {{ $w->created_at?->format('j M Y') }}</span></td>
                <td class="px-4 py-3">
                    @foreach ($w->admins->take(3) as $a)<div>{{ $a->name }} <span class="text-ink-3">{{ $a->email }}</span> @if($a->role === 'admin')<span class="text-[11.5px] text-ink-3">(admin)</span>@endif</div>@endforeach
                    @if ($w->admins->count() > 3)<div class="text-ink-3">+{{ $w->admins->count() - 3 }} more</div>@endif
                </td>
                <td class="px-4 py-3">{{ config("plans.plans.{$w->plan}.name") ?? $w->plan }}</td>
                <td class="px-4 py-3 text-end">{{ $w->members_count }}</td>
                <td class="px-4 py-3 text-end">{{ number_format($w->leads_count) }}</td>
                <td class="px-4 py-3">{{ $w->last_lead_at ? \Illuminate\Support\Carbon::parse($w->last_lead_at)->diffForHumans() : 'None' }}</td>
                <td class="px-4 py-3">@if($w->status === 'suspended')<span class="rounded-full bg-late-soft px-2 py-0.5 text-[12px] text-late">Suspended</span>@else<span class="rounded-full bg-ok-soft px-2 py-0.5 text-[12px] text-ok">Active</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="7" class="px-4 py-6 text-center text-ink-3">No company matches.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
