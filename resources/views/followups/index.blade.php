@extends('layouts.app')
@section('title', 'Follow-ups')

@section('content')
<x-page-head title="Follow-ups" sub="What people promised to do next, and what slipped. Only leads you may read are listed."/>

<section class="panel panel-flush">
    <div class="status-tabs" role="tablist">
        @foreach($tabs as $key => $label)
            <a href="{{ route('followups.index', ['tab' => $key]) }}" class="{{ $tab === $key ? 'active' : '' }}">{{ $label }}<b>{{ $counts[$key] }}</b></a>
        @endforeach
    </div>

    @if($tab === 'none')
        <div class="p-3 fs-sm text-muted-2 border-bottom">Leads someone has already contacted that have nothing planned next. A lead with no next step is how a promise gets lost.</div>
        <div class="table-scroll"><table class="table table-clean align-middle">
            <thead><tr><th>Lead</th><th>Owner</th><th>First contact</th><th></th></tr></thead>
            <tbody>@forelse($rows as $lead)
                <tr>
                    <td><a class="cell-main" href="{{ route('leads.show', $lead) }}">{{ $lead->fullName() }}</a><span class="cell-sub">{{ $lead->company }}</span></td>
                    <td><x-owner :owner="$lead->owner"/></td>
                    <td class="text-nowrap">{{ $time->show($lead->first_response_at) }}</td>
                    <td class="text-end"><a class="btn btn-outline-secondary btn-sm" href="{{ route('leads.show', $lead) }}#follow-ups">Plan the next step</a></td>
                </tr>
            @empty
                <tr><td colspan="4"><div class="empty"><i class="bi bi-check2-circle"></i>Every contacted lead has a next step.</div></td></tr>
            @endforelse</tbody>
        </table></div>
    @else
        <div class="table-scroll"><table class="table table-clean align-middle">
            <thead><tr><th>Lead</th><th>What</th><th>{{ $tab === 'done' ? 'Done' : 'Due' }}</th><th>Owner</th><th>Note</th></tr></thead>
            <tbody>@forelse($rows as $f)
                <tr>
                    <td><a class="cell-main" href="{{ route('leads.show', $f->lead) }}#follow-ups">{{ $f->lead->fullName() }}</a><span class="cell-sub">{{ $f->lead->company }}</span></td>
                    <td>{{ \App\Models\FollowUp::KINDS[$f->kind] }}@if($f->reschedules)<span class="cell-sub">moved {{ $f->reschedules }}×</span>@endif</td>
                    <td class="text-nowrap">@if($tab === 'done'){{ $time->show($f->completed_at) }}@else{{ $time->show($f->due_at) }}@if($tab === 'overdue')<span class="cell-sub text-danger">{{ $f->due_at->diffForHumans() }}@if($f->escalated_at) · manager told @endif</span>@endif @endif</td>
                    <td>{{ $f->owner?->name ?? 'No owner' }}</td>
                    <td class="fs-sm">{{ $tab === 'done' ? $f->outcome : $f->note }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty"><i class="bi bi-alarm"></i>@if($tab === 'overdue')Nothing is overdue.@elseif($tab === 'done')Nothing was completed in the last 30 days.@else Nothing here.@endif</div></td></tr>
            @endforelse</tbody>
        </table></div>
    @endif
    @if($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
</section>

<p class="fs-sm text-muted-2 mt-3">The scheduler reminds the owner when a follow-up falls due and tells the manager if it is still open {{ $grace }} minutes later. Both are recorded in the outbox; nothing is emailed or posted to Slack yet.</p>
@endsection
