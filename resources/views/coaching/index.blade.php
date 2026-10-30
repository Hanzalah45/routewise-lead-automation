@extends('layouts.app')
@section('title', 'Coaching')

@section('content')
<x-page-head title="Coaching" sub="Scorecards and coaching notes managers left on calls. A score is a person's judgement of one call."/>

<section class="panel mb-3">
    <div class="panel-head"><div><h2>Notes for me</h2><div class="sub">From calls on leads that are yours</div></div></div>
    <div class="panel-body">
        @if(! $linked)
            <p class="fs-sm text-muted-2 mb-0">Your login is not linked to an owner profile, so no notes can be matched to you. An admin links it on the Owners page.</p>
        @else
            @forelse($mine as $s)
                <div class="mb-3 pb-3 border-bottom fs-sm">
                    <div class="d-flex justify-content-between gap-2"><b>{{ $s->call?->lead?->fullName() }}</b><span class="tag {{ $s->percent >= 75 ? 'ok' : ($s->percent >= 50 ? 'warn' : 'bad') }}">{{ $s->percent }}%</span></div>
                    <div>{{ $s->coaching_note }}</div>
                    <div class="text-muted-2">From {{ $s->scorer?->name }}, {{ $s->created_at->diffForHumans() }}@if($s->call?->lead) · <a href="{{ route('leads.show', $s->call->lead) }}#calls">open the call</a>@endif</div>
                    @if($s->coaching_seen_at)<div class="text-muted-2">You marked this as read.</div>
                    @else<form method="post" action="{{ route('coaching.seen', $s->uuid) }}" class="mt-1">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">Mark as read</button></form>@endif
                </div>
            @empty
                <p class="fs-sm text-muted-2 mb-0">No coaching notes for you yet.</p>
            @endforelse
        @endif
    </div>
</section>

@can('review')
<section class="panel panel-flush">
    <div class="panel-head"><div><h2>All scorecards</h2><div class="sub">Latest 50</div></div></div>
    <div class="table-scroll"><table class="table table-clean align-middle">
        <thead><tr><th>Lead</th><th>Owner</th><th class="text-end">Score</th><th>Scored by</th><th>Coaching note</th><th>Read</th></tr></thead>
        <tbody>
        @forelse($all as $s)
            <tr>
                <td>@if($s->call?->lead)<a href="{{ route('leads.show', $s->call->lead) }}#calls">{{ $s->call->lead->fullName() }}</a>@else<span class="text-muted-2">—</span>@endif</td>
                <td>{{ $s->coachee?->name ?? 'Unassigned' }}</td>
                <td class="text-end num"><span class="tag {{ $s->percent >= 75 ? 'ok' : ($s->percent >= 50 ? 'warn' : 'bad') }}">{{ $s->percent }}%</span></td>
                <td>{{ $s->scorer?->name }}<span class="cell-sub">{{ $s->created_at->diffForHumans() }}</span></td>
                <td>{{ $s->coaching_note ?? '—' }}</td>
                <td>@if(! $s->coaching_note)<span class="text-muted-2">—</span>@elseif($s->coaching_seen_at)<span class="tag ok">Read</span>@else<span class="tag">Not yet</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="6"><div class="empty"><i class="bi bi-chat-square-heart"></i>No scorecards yet. Score an answered call on its lead page.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
</section>
@endcan
@endsection
