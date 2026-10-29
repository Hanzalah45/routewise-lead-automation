@extends('layouts.app')
@section('title', 'Automations')

@section('content')
@php($admin = auth()->user()->isAdmin())
<x-page-head title="Automations" sub="When something happens, and the conditions hold, do something inside your CRM. Every run is recorded below.">
    @if($admin)<a class="btn btn-primary btn-sm" href="{{ route('automations.create') }}"><i class="bi bi-plus-lg me-1"></i>New automation</a>@endif
</x-page-head>

@unless($admin)<div class="demo-banner sim-note" role="note"><i class="bi bi-lock"></i><div>Read-only. Only admins can change automations.</div></div>@endunless

<section class="panel panel-flush mb-3">
    <div class="panel-head"><h2>Your automations</h2><span class="sub">They only act inside your CRM: tasks, notes, owners and deal stages. They never send messages or call other systems.</span></div>
    @forelse($automations as $a)
        <div class="p-3 border-bottom d-flex gap-3 align-items-start flex-wrap">
            <div class="flex-grow-1" style="min-width:16rem">
                <div class="fw-medium">{{ $a->name }} @unless($a->enabled)<span class="tag">off</span>@endunless</div>
                <div class="fs-sm text-muted-2">{{ $a->summary() }}</div>
            </div>
            @if($admin)
                <form method="post" action="{{ route('automations.toggle', $a) }}">@csrf<button class="btn btn-outline-secondary btn-sm" type="submit">{{ $a->enabled ? 'Turn off' : 'Turn on' }}</button></form>
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('automations.edit', $a) }}">Edit</a>
                <form method="post" action="{{ route('automations.destroy', $a) }}" data-confirm="Its run history is deleted with it." data-confirm-title="Delete {{ $a->name }}?" data-confirm-ok="Delete">@csrf @method('DELETE')<button class="btn btn-outline-secondary btn-sm" type="submit">Delete</button></form>
            @endif
        </div>
    @empty
        <div class="empty"><i class="bi bi-lightning-charge"></i>No automations yet.@if($admin) Create one, for example: when a hot lead is saved, create a task to call within 2 hours.@endif</div>
    @endforelse
</section>

<section class="panel panel-flush">
    <div class="panel-head"><h2>Recent runs</h2><span class="sub">Last 25. A run is recorded once per automation and event.</span></div>
    <div class="table-scroll">
        <table class="table table-clean align-middle">
            <thead><tr><th>When</th><th>Automation</th><th>For</th><th>Result</th></tr></thead>
            <tbody>
            @forelse($runs as $r)
                <tr>
                    <td class="text-nowrap fs-sm">{{ $r->created_at->format('j M, H:i:s') }}</td>
                    <td>{{ $r->automation?->name ?? 'Deleted' }}</td>
                    <td class="mono fs-sm">{{ $r->subject }}</td>
                    <td><span class="tag {{ ['ok' => 'ok', 'failed' => 'bad', 'skipped' => 'warn'][$r->status] ?? '' }}">{{ $r->status }}</span> <span class="fs-sm text-muted-2">{{ $r->message }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4"><div class="empty"><i class="bi bi-clock-history"></i>Nothing has run yet.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
