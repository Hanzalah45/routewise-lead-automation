@extends('layouts.app')
@section('title', 'Audit log')

@section('content')
<x-page-head title="Audit log" sub="Who did what, and when. Entries cannot be edited or deleted here."/>

<section class="panel panel-flush">
    <div class="status-tabs">
        @foreach(['' => 'All', 'auth' => 'Sign-in', 'member' => 'Team', 'invitation' => 'Invitations', 'workspace' => 'Workspace'] as $k => $label)
            <a href="{{ route('audit.index', array_filter(['area' => $k])) }}" class="{{ $area === $k ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
    <div class="table-scroll">
    <table class="table table-clean align-middle">
        <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Detail</th></tr></thead>
        <tbody>
        @forelse($entries as $e)
            <tr>
                <td class="text-nowrap"><span title="{{ $e->created_at }}">{{ $e->created_at->format('j M, H:i:s') }}</span></td>
                <td>{{ $e->user?->name ?? 'System' }}<span class="cell-sub">{{ $e->ip }}</span></td>
                <td><span class="mono">{{ $e->action }}</span></td>
                <td class="fs-sm text-muted-2">{{ collect($e->meta ?? [])->map(fn ($v, $k) => $k.': '.(is_array($v) ? json_encode($v) : $v))->implode(' · ') }}</td>
            </tr>
        @empty
            <tr><td colspan="4"><div class="empty"><i class="bi bi-journal-text"></i>Nothing recorded yet.</div></td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @if($entries->hasPages())<div class="p-3 border-top">{{ $entries->links() }}</div>@endif
</section>
@endsection
