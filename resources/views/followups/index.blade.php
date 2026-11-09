@extends('layouts.shell')
@section('title', 'Follow-ups')

@section('content')
<div class="flex min-h-0 flex-1 flex-col">
    <header class="px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">Follow-ups</h1>
        <p class="mt-1 text-[14px] text-ink-2">What people promised to do next, and what slipped. Only leads you may read are listed.</p>
    </header>

    <nav class="flex gap-1 overflow-x-auto px-5 pb-3 md:px-8" aria-label="Follow-up lists">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('followups.index', ['tab' => $key]) }}" class="inline-flex h-9 shrink-0 items-center gap-2 rounded-full px-3.5 text-[13.5px] font-medium transition {{ $tab === $key ? 'bg-accent-soft text-accent' : 'text-ink-2 hover:bg-surface-3' }}">{{ $label }}<span class="text-[12px] {{ $tab === $key ? 'opacity-70' : 'text-ink-3' }}">{{ $counts[$key] }}</span></a>
        @endforeach
    </nav>

    <div class="min-h-0 flex-1 overflow-y-auto border-t border-line">
        @if ($tab === 'none')
            <p class="px-5 py-4 text-[13.5px] text-ink-2 md:px-8">Leads someone has already contacted that have nothing planned next. A lead with no next step is how a promise gets lost.</p>
            <ul role="list">
                @forelse ($rows as $lead)
                    <li><a href="{{ route('leads.focus', $lead->uuid) }}" class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line px-5 py-3.5 transition-colors hover:bg-surface-2 md:px-8">
                        <span class="min-w-0 flex-1 basis-56"><span class="block truncate text-[14.5px] font-semibold">{{ $lead->fullName() }}</span><span class="block truncate text-[13px] text-ink-3">{{ $lead->company ?: 'No company' }}</span></span>
                        <span class="hidden w-36 shrink-0 truncate text-[13px] text-ink-2 md:block">{{ $lead->owner?->name ?? 'Not assigned' }}</span>
                        <span class="w-44 shrink-0 text-[13px] text-ink-3">Contacted {{ $time->show($lead->first_response_at) }}</span>
                        <span class="shrink-0 text-[13px] font-medium text-accent">Plan the next step</span>
                    </a></li>
                @empty
                    <li class="px-6 py-20 text-center"><p class="text-[15px] font-medium">Every contacted lead has a next step.</p></li>
                @endforelse
            </ul>
        @else
            <ul role="list">
                @forelse ($rows as $f)
                    <li><a href="{{ route('leads.focus', $f->lead->uuid) }}" class="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-line px-5 py-3.5 transition-colors hover:bg-surface-2 md:px-8">
                        <span class="min-w-0 flex-1 basis-56">
                            <span class="block truncate text-[14.5px] font-semibold">{{ $f->lead->fullName() }}</span>
                            <span class="block truncate text-[13px] text-ink-3">{{ \App\Models\FollowUp::KINDS[$f->kind] }}@if ($f->reschedules) · moved {{ $f->reschedules }}×@endif @if ($tab === 'done' ? $f->outcome : $f->note) · {{ $tab === 'done' ? $f->outcome : $f->note }}@endif</span>
                        </span>
                        <span class="hidden w-36 shrink-0 truncate text-[13px] text-ink-2 md:block">{{ $f->owner?->name ?? 'No owner' }}</span>
                        <span class="w-44 shrink-0 text-[13px] {{ $tab === 'overdue' ? 'text-late' : 'text-ink-2' }}">
                            {{ $tab === 'done' ? $time->show($f->completed_at) : $time->show($f->due_at) }}
                            @if ($tab === 'overdue')<span class="block text-[12px]">{{ $f->due_at->diffForHumans() }}@if ($f->escalated_at) · manager told @endif</span>@endif
                        </span>
                    </a></li>
                @empty
                    <li class="px-6 py-20 text-center"><p class="text-[15px] font-medium">@if ($tab === 'overdue')Nothing is overdue.@elseif ($tab === 'done')Nothing was completed in the last 30 days.@else Nothing here.@endif</p></li>
                @endforelse
            </ul>
        @endif
        @if ($rows->hasPages())
            <div class="flex items-center justify-between px-5 py-4 text-[13px] md:px-8">
                @if ($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Previous</a>@else<span></span>@endif
                <span class="text-ink-3">Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>
                @if ($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}" class="font-medium text-ink-2 hover:text-ink">Next</a>@else<span></span>@endif
            </div>
        @endif
        <p class="px-5 py-4 text-[12.5px] text-ink-3 md:px-8">The scheduler reminds the owner when a follow-up falls due and tells the manager if it is still open {{ $grace }} minutes later. Both are recorded in the outbox; nothing is emailed or posted to Slack yet.</p>
    </div>
</div>
@endsection
