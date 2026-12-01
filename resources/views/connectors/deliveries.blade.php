@extends('layouts.shell')
@section('title', __('What was sent'))

@section('content')
<div class="flex min-h-0 flex-1 flex-col overflow-y-auto">
    <header class="shrink-0 px-5 pt-6 pb-4 md:px-8">
        <h1 class="text-[28px] font-semibold leading-[34px] tracking-[-0.02em]">{{ __('What was sent') }}</h1>
        <p class="mt-1 text-[14px] text-ink-2"><a href="{{ route('connectors.edit', $connector->uuid) }}" class="underline">{{ $connector->name }}</a> · {{ $connector->label() }}</p>
    </header>

    <div class="border-t border-line">
        @if ($rows->total() === 0)
            <p class="px-5 py-6 text-[14px] text-ink-3 md:px-8">{{ __('Nothing has been sent to this tool yet. New leads appear here a minute after they are saved.') }}</p>
        @else
            <ul role="list" class="px-5 md:px-8">
                @foreach ($rows as $d)
                    @php $tone = ['sent' => 'bg-ok-soft text-ok', 'dead' => 'bg-late-soft text-late', 'pending' => 'bg-warn-soft text-warn', 'sending' => 'bg-warn-soft text-warn', 'skipped' => 'bg-surface-3 text-ink-2'][$d->status] ?? 'bg-surface-3 text-ink-2'; @endphp
                    <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 border-b border-line py-3.5">
                        <div class="min-w-0">
                            <p class="break-words text-[14.5px] font-medium">{{ $d->lead?->fullName() ?? 'Lead removed' }}</p>
                            <p class="text-[12.5px] text-ink-3">@if ($d->delivered_at) Sent {{ $d->delivered_at->diffForHumans() }} @else Tried {{ $d->attempts }} time{{ $d->attempts === 1 ? '' : 's' }}@if ($d->next_attempt_at && $d->status === 'pending'), next {{ $d->next_attempt_at->diffForHumans() }}@endif @endif</p>
                            @if ($d->error)<p class="mt-0.5 break-words text-[12.5px] text-late">{{ $d->error }}</p>@endif
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="rounded-full px-2.5 py-0.5 text-[12px] font-medium {{ $tone }}">{{ \App\Models\ConnectorDelivery::STATUSES[$d->status] ?? $d->status }}</span>
                            @if (in_array($d->status, ['dead', 'pending'], true))<form method="post" action="{{ route('connectors.retry', [$connector->uuid, $d->id]) }}">@csrf<button type="submit" class="h-9 rounded-lg border border-line-strong px-3 text-[13px] font-medium text-ink-2 hover:bg-surface-3">{{ __('Send again') }}</button></form>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <x-ui.pager :page="$rows" noun="copies"/>
        @endif
    </div>
</div>
@endsection
