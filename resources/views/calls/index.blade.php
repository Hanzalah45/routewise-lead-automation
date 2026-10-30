@extends('layouts.app')
@section('title', 'Calls')

@section('content')
@php($review = auth()->user()->can('review'))
<x-page-head title="Calls" sub="Calls your phone system reported. A call joins a lead only when exactly one lead has that number."/>

@if(! \App\Services\Calls\ZoomConnection::isConnected())
    <div class="notice mb-3">No phone system is connected, so no calls arrive here. <a href="{{ route('integrations.index') }}#zoom">See Integrations</a>.</div>
@endif

<section class="panel panel-flush">
    <div class="status-tabs" role="tablist">
        @foreach($tabs as $key => $label)
            @continue($key === 'unmatched' && ! $review)
            <a href="{{ route('calls.index', ['tab' => $key]) }}" class="{{ $tab === $key ? 'active' : '' }}">{{ $label }}<b>{{ $counts[$key] }}</b></a>
        @endforeach
    </div>
    <div class="table-scroll"><table class="table table-clean align-middle">
        <thead><tr><th>When</th><th>Call</th><th>Lead</th><th>Result</th><th>Review</th></tr></thead>
        <tbody>
        @forelse($rows as $c)
            <tr>
                <td class="text-nowrap">{{ $time->show($c->started_at ?? $c->created_at) }}</td>
                <td>{{ ['inbound' => 'Incoming', 'outbound' => 'Outgoing', 'unknown' => 'Call'][$c->direction] }}<span class="cell-sub">{{ $c->from_number ?? '?' }} → {{ $c->to_number ?? '?' }}</span></td>
                <td>@if($c->lead)<a href="{{ route('leads.show', $c->lead) }}#calls">{{ $c->lead->fullName() }}</a>@if($c->match_state === 'manual')<span class="cell-sub">attached by a person</span>@endif
                    @else<span class="text-muted-2">{{ $c->match_state === 'ambiguous' ? 'More than one lead has this number' : 'No lead has this number' }}</span>
                        @if($review)<form method="post" action="{{ route('calls.attach', $c) }}" class="d-flex gap-1 mt-1">@csrf<input class="form-control form-control-sm" name="lead" placeholder="Lead ID from its page address" aria-label="Lead ID" required><button class="btn btn-outline-secondary btn-sm" type="submit">Attach</button></form>@error('lead')<div class="text-danger fs-xs">{{ $message }}</div>@enderror @endif @endif</td>
                <td>{{ \App\Models\CallRecord::STATUSES[$c->status] }}@if($c->talk_seconds)<span class="cell-sub">talk time {{ intdiv($c->talk_seconds, 60) }} min {{ $c->talk_seconds % 60 }} s</span>@endif
                    @if($c->has_recording)
                        @if($review && \App\Services\Calls\ZoomConnection::hasApi())<audio controls preload="none" class="d-block mt-1" style="max-width:260px" src="{{ route('calls.recording', $c) }}"></audio>
                        @else<span class="cell-sub">Recording exists in Zoom (not played here)</span>@endif
                    @endif</td>
                <td>@if($c->review_status === 'reviewed')<span class="tag ok">Reviewed</span><span class="cell-sub">{{ $c->reviewer?->name }}@if($c->review_note): {{ $c->review_note }}@endif</span>
                    @elseif($review && $c->lead_id && $c->isFinal())<form method="post" action="{{ route('calls.review', $c) }}" class="d-flex gap-1">@csrf<input class="form-control form-control-sm" name="note" maxlength="500" placeholder="Note (optional)" aria-label="Review note"><button class="btn btn-outline-secondary btn-sm" type="submit">Mark reviewed</button></form>
                    @else<span class="text-muted-2">—</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="empty"><i class="bi bi-telephone"></i>No calls here.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
</section>
<p class="fs-sm text-muted-2 mt-3">"Connected" means the phone system says the call was answered. It does not say anything useful was discussed, so it never counts as first contact until a person confirms it on the lead.</p>
@endsection
