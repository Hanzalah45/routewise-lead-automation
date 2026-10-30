@extends('layouts.app')
@section('title', 'Inbox')

@section('content')
<x-page-head title="Inbox" sub="Who wrote last, across email and WhatsApp. Replies reach here only through the channels you connected."/>

@unless(\App\Services\Email\InboundEmailConnection::isConnected())
    <div class="notice mb-3">Customer emails are not arriving here yet: no inbound email address is set up. WhatsApp replies arrive only when WhatsApp is connected. <a href="{{ route('integrations.index') }}#mailbox">See Integrations</a>.</div>
@endunless

<section class="panel panel-flush">
    <div class="status-tabs" role="tablist">
        @foreach($tabs as $key => $label)
            @continue($key === 'unmatched' && ! $review)
            <a href="{{ route('inbox.index', ['tab' => $key]) }}" class="{{ $tab === $key ? 'active' : '' }}">{{ $label }}<b>{{ $counts[$key] }}</b></a>
        @endforeach
    </div>

    @if($tab === 'unmatched')
        @forelse($rows as $u)
            <div class="attention-item" style="align-items:flex-start">
                <span class="avatar ghost"><i class="bi {{ $u->channel === 'email' ? 'bi-envelope' : 'bi-whatsapp' }}"></i></span>
                <div class="grow">
                    <div class="d-flex justify-content-between gap-3"><span class="cell-main">{{ $u->subject ?: 'No subject' }}</span><span class="cell-sub text-nowrap">{{ $u->received_at->diffForHumans() }}</span></div>
                    <span class="cell-sub">From <span class="mono">{{ $u->from_address }}</span> · {{ $u->match_state === 'ambiguous' ? 'More than one lead has this address' : 'No lead has this address' }}</span>
                    <div class="mt-1 fs-sm" style="white-space:pre-wrap">{{ \Illuminate\Support\Str::limit($u->body, 400) }}</div>
                    <div class="d-flex gap-2 mt-2 flex-wrap">
                        <form method="post" action="{{ route('inbox.attach', $u) }}" class="d-flex gap-1">@csrf<input class="form-control form-control-sm" name="lead" placeholder="Lead ID from its page address" aria-label="Lead ID" required><button class="btn btn-outline-secondary btn-sm" type="submit">Attach</button></form>
                        <form method="post" action="{{ route('inbox.dismiss', $u) }}">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">Dismiss</button></form>
                    </div>
                    @error('lead')<div class="text-danger fs-xs">{{ $message }}</div>@enderror
                </div>
            </div>
        @empty
            <div class="empty"><i class="bi bi-inbox"></i>Nothing is waiting for a person to place it.</div>
        @endforelse
    @else
        @forelse($rows as $m)
            <a class="attention-item text-decoration-none" href="{{ route('leads.show', $m->lead) }}#{{ $m->channel === 'email' ? 'email' : 'conversation' }}" style="align-items:flex-start">
                <span class="avatar ghost"><i class="bi {{ $m->channel === 'email' ? 'bi-envelope' : 'bi-whatsapp' }}"></i></span>
                <div class="grow">
                    <div class="d-flex justify-content-between gap-3"><span class="cell-main">{{ $m->lead->fullName() }}@if($m->lead->handover_at) <span class="tag bad">Needs a person</span>@endif</span><span class="cell-sub text-nowrap">{{ $m->created_at->diffForHumans() }}</span></div>
                    <span class="cell-sub">{{ $m->direction === 'in' ? 'They wrote' : 'You wrote' }} by {{ $m->channel === 'email' ? 'email' : 'WhatsApp' }}@if($m->subject): {{ $m->subject }}@endif · Owner {{ $m->lead->owner?->name ?? 'unassigned' }}</span>
                    <div class="mt-1 fs-sm">{{ \Illuminate\Support\Str::limit($m->body, 200) }}</div>
                </div>
            </a>
        @empty
            <div class="empty"><i class="bi bi-inbox"></i>{{ $tab === 'reply' ? 'No customer is waiting for a reply.' : 'No conversations yet.' }}</div>
        @endforelse
    @endif
    @if($rows->hasPages())<div class="p-3 border-top">{{ $rows->links() }}</div>@endif
</section>
<p class="fs-sm text-muted-2 mt-3">"Needs a reply" means the customer's message is the newest one on that lead. Routewise cannot see mail or messages sent outside it unless they were forwarded here.</p>
@endsection
