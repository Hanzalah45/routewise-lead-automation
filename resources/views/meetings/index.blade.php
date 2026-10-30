@extends('layouts.app')
@section('title', 'Meetings')

@section('content')
@php($canAct = auth()->user()->canAct())
<x-page-head title="Meetings" sub="Meetings planned with leads, in {{ $time->zone() }}. This is Routewise's own list: nothing is written to Google or Outlook, and nobody is invited by it."/>

<section class="panel panel-flush">
    <div class="status-tabs" role="tablist">
        @foreach($tabs as $key => $label)
            <a href="{{ route('meetings.index', ['tab' => $key]) }}" class="{{ $tab === $key ? 'active' : '' }}">{{ $label }}<b>{{ $counts[$key] }}</b></a>
        @endforeach
    </div>
    <div class="table-scroll"><table class="table table-clean align-middle">
        <thead><tr><th>When</th><th>Meeting</th><th>Lead</th><th>Owner</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse($rows as $m)
            <tr>
                <td class="text-nowrap">{{ $time->show($m->starts_at) }}<span class="cell-sub">to {{ $time->show($m->ends_at, 'H:i') }}</span></td>
                <td>{{ $m->title }}@if($m->location)<span class="cell-sub">{{ $m->location }}</span>@endif</td>
                <td><a href="{{ route('leads.show', $m->lead) }}#meetings">{{ $m->lead->fullName() }}</a></td>
                <td>{{ $m->owner?->name ?? 'No owner' }}</td>
                <td><span class="tag {{ ['scheduled' => 'info', 'done' => 'ok', 'no_show' => 'bad', 'cancelled' => ''][$m->status] }}">{{ \App\Models\Meeting::STATUSES[$m->status] }}</span>@if($m->outcome)<span class="cell-sub">{{ $m->outcome }}</span>@endif</td>
                <td class="text-end"><a class="btn btn-link btn-sm" href="{{ route('meetings.ics', $m) }}">.ics</a></td>
            </tr>
        @empty
            <tr><td colspan="6"><div class="empty"><i class="bi bi-calendar-event"></i>{{ $tab === 'close' ? 'Every past meeting has an outcome.' : 'No meetings here.' }}</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
</section>
<p class="fs-sm text-muted-2 mt-3">A meeting past its end that still says Scheduled is listed under "Needs an outcome", so a held meeting or a no-show is never left unrecorded. Syncing with Google or Microsoft calendars is not built.</p>
@endsection
